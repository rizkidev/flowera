<?php

namespace App\Http\Controllers;

use App\Models\IntegrationApiKey;
use App\Models\MuseWorker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class IntegrationApiKeyController extends Controller
{
    public function docs(Request $request): Response
    {
        return $this->render($request);
    }

    public function store(Request $request): Response
    {
        $user = $request->user();
        $user->ensureWorkspace();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $rawKey = 'flw_' . Str::random(48);
        IntegrationApiKey::create([
            'user_id' => $user->id,
            'workspace_id' => $user->workspace_id,
            'name' => $data['name'],
            'key_prefix' => substr($rawKey, 0, 12),
            'key_hash' => hash('sha256', $rawKey),
        ]);

        return $this->render($request, [
            'status' => 'API key integrasi dibuat. Salin sekarang, key hanya tampil sekali.',
            'newIntegrationKey' => $rawKey,
        ]);
    }

    public function revoke(Request $request, IntegrationApiKey $key): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            (int) $key->user_id === (int) $user->id
            && (int) $key->workspace_id === (int) $user->workspace_id,
            403
        );
        if (! $key->revoked_at) {
            $key->update(['revoked_at' => now()]);
        }
        return redirect()->route('dokumentasi-api')
            ->with('status', 'API key integrasi dicabut.');
    }

    private function render(Request $request, array $extra = []): Response
    {
        $user = $request->user();
        $keys = collect();
        $workers = collect();
        if ($user) {
            $user->ensureWorkspace();
            $keys = IntegrationApiKey::where('user_id', $user->id)
                ->where('workspace_id', $user->workspace_id)
                ->orderByDesc('id')->get();
            $workers = MuseWorker::where('workspace_id', $user->workspace_id)
                ->where('status', 'approved')->orderBy('id')->get();
        }

        return response()->view('dokumentasi-api', array_merge([
            'integrationKeys' => $keys,
            'integrationWorkers' => $workers,
            'newIntegrationKey' => null,
            'status' => session('status'),
        ], $extra))->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
