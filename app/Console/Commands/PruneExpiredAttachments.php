<?php

namespace App\Console\Commands;

use App\Services\AttachmentRetention;
use Illuminate\Console\Command;

class PruneExpiredAttachments extends Command
{
    protected $signature = 'flowera:prune-expired-attachments';

    protected $description = 'Hapus file lampiran chat yang berumur lebih dari 7 hari (pesan dan caption tetap ada)';

    public function handle(): int
    {
        $stats = AttachmentRetention::prune();

        $this->info(sprintf(
            'Lampiran kedaluwarsa dibersihkan: %d file (%d byte bebas) dari %d pesan, %d gagal, %d chunked upload belum selesai (%d byte bebas).',
            $stats['files'],
            $stats['bytes'],
            $stats['messages'],
            $stats['failed'],
            $stats['chunk_uploads'],
            $stats['chunk_bytes'],
        ));

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
