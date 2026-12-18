<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien Pluto Marketplace (Studio v1.1).
 * Studio mengirim berkas .pluto hasil ekspor ke POST {MARKETPLACE}/api/submissions/from-studio
 * dengan Token Studio milik guru (Bearer). Token dibuat di Marketplace › Profil kreator.
 */
class MarketplaceClient
{
    public static function enabled(): bool
    {
        return (string) config('pluto.marketplace_url') !== '';
    }

    private static function http(string $token)
    {
        return Http::withToken($token)->acceptJson()->timeout(120)->connectTimeout(10)
            ->withUserAgent('PlutoStudio/1.1');
    }

    private static function url(string $path): string
    {
        return config('pluto.marketplace_url').'/api/'.ltrim($path, '/');
    }

    /** @return array{ok: bool, status: int, data: array, message: string} */
    private static function wrap(callable $fn): array
    {
        try {
            /** @var Response $res */
            $res = $fn();
        } catch (ConnectionException $e) {
            return ['ok' => false, 'status' => 0, 'data' => [], 'message' => 'Marketplace tidak dapat dihubungi. Periksa alamat Marketplace dan koneksi internet server.'];
        }
        $data = (array) ($res->json() ?? []);
        $msg = $data['message'] ?? null;
        if (! $msg && isset($data['errors'])) {
            $first = collect($data['errors'])->flatten()->first();
            $msg = is_string($first) ? $first : null;
        }
        return ['ok' => $res->successful(), 'status' => $res->status(), 'data' => $data, 'message' => $msg ?: ($res->successful() ? 'OK' : 'Marketplace menolak permintaan ('.$res->status().').')];
    }

    public static function ping(string $token): array
    {
        return self::wrap(fn () => self::http($token)->get(self::url('studio/ping')));
    }

    public static function send(User $u, string $absPath, string $filename, array $meta): array
    {
        $token = (string) $u->marketplace_token;
        return self::wrap(fn () => self::http($token)->attach('file', fopen($absPath, 'r'), $filename, ['Content-Type' => 'application/vnd.pluto-media+zip'])
            ->post(self::url('submissions/from-studio'), $meta));
    }

    public static function status(User $u, array $mediaIds): array
    {
        return self::wrap(fn () => self::http((string) $u->marketplace_token)->post(self::url('studio/status'), ['media_ids' => $mediaIds]));
    }
}
