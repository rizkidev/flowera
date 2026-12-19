<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Group @mentions, WhatsApp-style.
 *
 * Storage: one message_mentions row per tagged user (query "messages
 * tagging me" = join on user_id), plus messages.mention_all when the
 * sender used @all (rows are still written for every other
 * participant, so unread-mention counting stays uniform).
 * conversation_participants.mention_unread_count drives the "@"
 * badge in the chat list and is cleared when the room is opened.
 *
 * The composer popover sends the exact mentioned_user_ids it picked
 * (names can be multi-word); API senders without that list are
 * parsed from the text: @all and @Participant Name.
 */
class MessageMentions
{
    /**
     * Record mentions for a freshly created group message.
     * Returns the mention payload for the formatted message.
     */
    public static function record(
        Message $message,
        Conversation $conversation,
        ?array $explicitUserIds = null,
        ?bool $explicitAll = null,
    ): array {
        if (! $conversation->isGroup() || ! self::ready()) {
            return self::payload($message);
        }

        $participants = $conversation->participants()
            ->get(['users.id', 'users.name'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'name' => (string) $p->name])
            ->all();
        $participantIds = array_column($participants, 'id');
        $body = (string) ($message->body ?? '');

        $mentionAll = $explicitAll === true
            || (bool) preg_match('/(?<![\w@])@all(?![\w])/iu', $body);

        $ids = [];
        foreach ($explicitUserIds ?? [] as $id) {
            $id = (int) $id;
            // Only real group participants can be tagged; anything
            // else from the client is ignored, never trusted.
            if (in_array($id, $participantIds, true)) {
                $ids[] = $id;
            }
        }

        // Parse @Name from the text (longest names first so
        // "Anto General Manager" wins over a shorter "Anto").
        $byLength = $participants;
        usort($byLength, fn ($a, $b) => mb_strlen($b['name']) <=> mb_strlen($a['name']));
        foreach ($byLength as $participant) {
            if ($participant['name'] === '') {
                continue;
            }
            $pattern = '/(?<![\w@])@' . preg_quote($participant['name'], '/') . '(?![\w])/iu';
            if (preg_match($pattern, $body)) {
                $ids[] = $participant['id'];
            }
        }

        if ($mentionAll) {
            $ids = array_merge($ids, $participantIds);
        }

        // A quote-reply in a group tags the original sender, even
        // when the body has no @Name. This is what stops every
        // worker answering a reply meant for one worker: Pak Riza
        // replying to Billy must be Billy's task, not Alan's.
        $replyToSenderId = self::replyToSenderId($message);
        if ($replyToSenderId !== null && in_array($replyToSenderId, $participantIds, true)) {
            $ids[] = $replyToSenderId;
        }

        // The sender tagging themselves is not a mention.
        $ids = array_values(array_unique(array_filter(
            $ids,
            fn (int $id) => $id !== (int) $message->sender_id
        )));

        if ($mentionAll && Schema::hasColumn('messages', 'mention_all')) {
            $message->forceFill(['mention_all' => true])->save();
        }

        $now = now();
        foreach ($ids as $userId) {
            $inserted = DB::table('message_mentions')->insertOrIgnore([
                'message_id' => $message->id,
                'user_id' => $userId,
                'created_at' => $now,
            ]);
            if ($inserted > 0 && Schema::hasColumn('conversation_participants', 'mention_unread_count')) {
                $conversation->participantRecords()
                    ->where('user_id', $userId)
                    ->increment('mention_unread_count');
            }
        }

        $message->load('mentionedUsers');

        return self::payload($message);
    }

    /** Mention fields merged into every formatted message payload. */
    public static function payload(Message $message, ?int $currentUserId = null): array
    {
        $mentions = [];
        if (self::ready()) {
            $users = $message->relationLoaded('mentionedUsers')
                ? $message->mentionedUsers
                : $message->mentionedUsers()->get(['users.id', 'users.name']);
            $mentions = $users
                ->map(fn ($u) => ['user_id' => (int) $u->id, 'name' => $u->name])
                ->values()
                ->all();
        }

        $replyToSenderId = self::replyToSenderId($message);
        $replyToSenderName = self::replyToSenderName($message);

        // Keep payloads consistent even for reply messages created
        // before reply-as-tag recording existed: in a group, the
        // original sender is a mentioned user.
        if ($replyToSenderId !== null
            && $replyToSenderId !== (int) $message->sender_id
            && self::isGroupMessage($message)
            && ! in_array($replyToSenderId, array_column($mentions, 'user_id'), true)) {
            $mentions[] = ['user_id' => $replyToSenderId, 'name' => $replyToSenderName];
        }

        $ids = array_column($mentions, 'user_id');
        $replyTargetsMe = $currentUserId !== null && $replyToSenderId === $currentUserId;

        return [
            'mentions' => $mentions,
            'mentioned_user_ids' => $ids,
            'mention_all' => (bool) ($message->mention_all ?? false),
            'mentions_me' => $currentUserId !== null
                && (in_array($currentUserId, $ids, true) || $replyTargetsMe),
            'reply_to_sender_id' => $replyToSenderId,
            'reply_to_sender_name' => $replyToSenderName,
            'reply_targets_me' => $replyTargetsMe,
        ];
    }

    /**
     * Plain text as safe HTML with http/https URLs turned into
     * clickable links (new tab, noopener). Everything else stays
     * escaped, so message text can never inject markup.
     */
    public static function linkifyHtml(string $text): string
    {
        $spans = [];
        $html = self::linkifyEscaped(e($text), $spans);

        return strtr($html, $spans);
    }

    /**
     * Replace URLs in already-escaped HTML with placeholders and
     * register the anchor markup in $spans. Running this before the
     * mention pass keeps "@Name" inside a URL from being highlighted
     * and keeps mention spans out of href attributes.
     */
    private static function linkifyEscaped(string $html, array &$spans): string
    {
        // Placeholder markers typed by a user must not collide.
        $html = str_replace(["\u{E000}", "\u{E001}"], '', $html);

        return preg_replace_callback('~https?://[^\s<]+~iu', function (array $m) use (&$spans) {
            [$url, $trailing] = self::splitTrailingPunctuation($m[0]);
            if ($url === '' || ! preg_match('~^https?://[^/\s]+~iu', $url)) {
                return $m[0];
            }
            $key = "\u{E000}" . count($spans) . "\u{E001}";
            $spans[$key] = '<a class="flowera-message-link" href="' . $url
                . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>';

            return $key . $trailing;
        }, $html);
    }

    /**
     * Split sentence punctuation that is not part of the URL off its
     * end: "lihat https://example.com/a." links without the dot,
     * "(https://example.com/a)" without the closing bracket, while
     * balanced brackets inside the URL are kept.
     */
    private static function splitTrailingPunctuation(string $url): array
    {
        $trailing = '';
        while ($url !== '') {
            $last = mb_substr($url, -1);
            if (in_array($last, ['.', ',', ';', ':', '!', '?', '…'], true)) {
                $trailing = $last . $trailing;
                $url = mb_substr($url, 0, -1);
                continue;
            }
            $matched = false;
            foreach (['&quot;', '&#039;', '&gt;', '&lt;'] as $entity) {
                if (str_ends_with($url, $entity)) {
                    $trailing = $entity . $trailing;
                    $url = substr($url, 0, -strlen($entity));
                    $matched = true;
                    break;
                }
            }
            if ($matched) {
                continue;
            }
            if (($last === ')' && substr_count($url, ')') > substr_count($url, '('))
                || ($last === ']' && substr_count($url, ']') > substr_count($url, '['))
                || ($last === '}' && substr_count($url, '}') > substr_count($url, '{'))) {
                $trailing = $last . $trailing;
                $url = mb_substr($url, 0, -1);
                continue;
            }
            break;
        }

        return [$url, $trailing];
    }

    /**
     * Message body as safe HTML with tagged names highlighted and
     * URLs clickable. The stored body stays clean "@Name" text.
     */
    public static function renderHtml(Message $message, ?int $currentUserId = null): string
    {
        $spans = [];
        $html = self::linkifyEscaped(e((string) ($message->body ?? '')), $spans);
        if ($html === '' || ! self::ready()) {
            return strtr($html, $spans);
        }

        $payload = self::payload($message, $currentUserId);
        $targets = [];
        if ($payload['mention_all']) {
            $targets[] = ['label' => 'all', 'me' => $currentUserId !== null
                && (int) $message->sender_id !== $currentUserId];
        }
        foreach ($payload['mentions'] as $mention) {
            $targets[] = [
                'label' => $mention['name'],
                'me' => $currentUserId !== null && $mention['user_id'] === $currentUserId,
            ];
        }
        usort($targets, fn ($a, $b) => mb_strlen($b['label']) <=> mb_strlen($a['label']));

        // Placeholder pass so a shorter name never matches inside an
        // already-highlighted longer one (URL placeholders from the
        // linkify pass above share the same span table).
        foreach ($targets as $target) {
            $pattern = '/(?<![\w@])@' . preg_quote(e($target['label']), '/') . '(?![\w])/iu';
            $html = preg_replace_callback($pattern, function (array $m) use (&$spans, $target) {
                $class = $target['me']
                    ? 'mention-tag mention-me font-semibold text-light-primary dark:text-dark-primary bg-light-primary/15 dark:bg-dark-primary/20 rounded px-0.5'
                    : 'mention-tag font-semibold text-light-primary dark:text-dark-primary';
                $key = "\u{E000}" . count($spans) . "\u{E001}";
                $spans[$key] = '<span class="' . $class . '">' . $m[0] . '</span>';

                return $key;
            }, $html);
        }

        return strtr($html, $spans);
    }

    /** Clear the "@" badge counter when the room is opened/read. */
    public static function clearUnread(Conversation $conversation, int $userId): void
    {
        if (! Schema::hasColumn('conversation_participants', 'mention_unread_count')) {
            return;
        }
        $conversation->participantRecords()
            ->where('user_id', $userId)
            ->update(['mention_unread_count' => 0]);
    }

    private static function replyToSenderId(Message $message): ?int
    {
        if (! $message->reply_to_id) {
            return null;
        }
        if ($message->relationLoaded('replyTo')) {
            return $message->replyTo ? (int) $message->replyTo->sender_id : null;
        }
        $senderId = Message::whereKey($message->reply_to_id)->value('sender_id');

        return $senderId !== null ? (int) $senderId : null;
    }

    private static function replyToSenderName(Message $message): ?string
    {
        if (! $message->reply_to_id) {
            return null;
        }
        if ($message->relationLoaded('replyTo')) {
            return $message->replyTo?->sender?->name;
        }
        $original = Message::with('sender:id,name')->find($message->reply_to_id);

        return $original?->sender?->name;
    }

    private static function isGroupMessage(Message $message): bool
    {
        if ($message->relationLoaded('conversation')) {
            return (bool) $message->conversation?->isGroup();
        }
        $conversation = Conversation::find($message->conversation_id);

        return (bool) $conversation?->isGroup();
    }

    private static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('message_mentions');
    }
}
