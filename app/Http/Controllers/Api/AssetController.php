<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AuditEvent;
use App\Models\Page;
use App\Services\Access;
use App\Services\DocumentText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AssetController extends Controller
{
    private function disk()
    {
        return Storage::disk(config('pluto.storage_disk'));
    }

    public function index(Request $r, $id)
    {
        $p = $this->viewable($id);
        $q = Asset::where('school_id', $p->school_id);
        if ($r->query('scope') !== 'sekolah') {
            $q->where('project_id', $p->id);
        }
        if ($k = $r->query('kind')) {
            $q->where('kind', $k);
        }
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('original_name', 'like', "%$s%")->orWhere('alt_text', 'like', "%$s%"));
        }
        $assets = $q->orderByDesc('id')->limit(500)->get();
        $usage = $this->usageMap($p->id);
        return ['assets' => $assets->map(fn ($a) => $a->toClient() + ['used' => $usage[$a->id] ?? 0])];
    }

    private function usageMap(int $projectId): array
    {
        $map = [];
        foreach (Page::where('project_id', $projectId)->get(['components', 'background']) as $pg) {
            $json = json_encode([$pg->components, $pg->background]);
            preg_match_all('/"asset:(\d+)"/', $json, $m);
            foreach ($m[1] as $aid) {
                $map[(int) $aid] = ($map[(int) $aid] ?? 0) + 1;
            }
        }
        return $map;
    }

    private function kindFor(string $mime, string $ext): ?string
    {
        foreach (config('pluto.allowed_mimes') as $kind => $mimes) {
            if (in_array($mime, $mimes, true) && in_array($ext, config('pluto.allowed_ext')[$kind], true)) {
                return $kind;
            }
        }
        // beberapa server melaporkan mime umum; cocokkan dengan ekstensi + awalan mime
        foreach (config('pluto.allowed_ext') as $kind => $exts) {
            if (in_array($ext, $exts, true) && ($kind === 'document' ? in_array($mime, ['application/octet-stream', 'application/zip'], true) : str_starts_with($mime, $kind === 'image' ? 'image/' : $kind.'/'))) {
                return $kind;
            }
        }
        return null;
    }

    public function upload(Request $r, $id)
    {
        $p = $this->editable($id);
        $r->validate([
            'file' => 'required|file',
            'duration' => 'nullable|numeric|min:0',
            'width' => 'nullable|integer|min:0',
            'height' => 'nullable|integer|min:0',
            'alt_text' => 'nullable|string|max:500',
            'rights' => 'nullable|in:milik_sendiri,izin_tertulis,lisensi_terbuka,domain_publik,kutipan_wajar,belum_jelas',
            'attribution' => 'nullable|string|max:2000',
        ]);
        $file = $r->file('file');
        if (! $file->isValid()) {
            abort(422, 'Unggahan gagal. Periksa batas ukuran unggah di server (upload_max_filesize).');
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $kind = $this->kindFor($mime, $ext);
        if (! $kind) {
            abort(422, 'Jenis berkas tidak didukung ('.$ext.'). Gunakan gambar PNG/JPG/WEBP/GIF, audio MP3/OGG/WAV/M4A, video MP4/WEBM, atau dokumen PDF/DOCX/TXT.');
        }
        $max = config('pluto.upload_max_mb')[$kind] * 1024 * 1024;
        if ($file->getSize() > $max) {
            abort(422, 'Ukuran berkas melebihi batas '.config('pluto.upload_max_mb')[$kind].' MB untuk '.$kind.'.');
        }
        $sha = hash_file('sha256', $file->getRealPath());
        $key = 'assets/'.$p->school_id.'/'.date('Y/m').'/'.Str::uuid().'.'.$ext;
        $this->disk()->putFileAs(dirname($key), $file, basename($key));

        $a = new Asset([
            'school_id' => $p->school_id,
            'project_id' => $p->id,
            'uploaded_by' => $this->user()->id,
            'kind' => $kind,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
            'mime' => $mime,
            'ext' => $ext,
            'size' => $file->getSize(),
            'sha256' => $sha,
            'storage_key' => $key,
            'alt_text' => $r->input('alt_text'),
            'rights' => $r->input('rights', 'belum_jelas'),
            'attribution' => $r->input('attribution'),
            'status' => 'siap',
        ]);
        $local = $this->disk()->path($key);
        if ($kind === 'image') {
            $info = @getimagesize($local);
            if (! $info) {
                $this->disk()->delete($key);
                abort(422, 'Berkas gambar rusak atau tidak dapat dibaca.');
            }
            $a->width = $info[0];
            $a->height = $info[1];
            $a->thumb_key = $this->thumbnail($local, $key);
        }
        if (in_array($kind, ['audio', 'video'], true)) {
            $a->duration_seconds = $r->input('duration') ?: $this->probeDuration($local);
            if ($kind === 'video') {
                $a->width = $r->input('width');
                $a->height = $r->input('height');
            }
        }
        if ($kind === 'document') {
            $a->extracted_text = DocumentText::extract($local, $ext);
            $a->rights = $r->input('rights', 'milik_sendiri');
        }
        $a->save();
        AuditEvent::log('aset_diunggah', $a, ['project_id' => $p->id, 'name' => $a->original_name]);

        $warn = null;
        if ($kind === 'video' && $a->duration_seconds > config('pluto.video_max_seconds')) {
            $warn = 'Video lebih dari 15 menit. Video ini akan menahan ekspor sampai diganti.';
        }
        if ($kind === 'document' && ! $a->extracted_text) {
            $warn = 'Teks dokumen tidak dapat dibaca (mungkin hasil pindaian). AI tidak dapat memakai dokumen ini.';
        }
        return ['asset' => $a->toClient() + ['used' => 0], 'warning' => $warn];
    }

    private function thumbnail(string $local, string $key): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        try {
            $src = @imagecreatefromstring(file_get_contents($local));
            if (! $src) {
                return null;
            }
            $w = imagesx($src);
            $h = imagesy($src);
            $tw = min(360, $w);
            $th = max(1, (int) round($h * $tw / $w));
            $dst = imagecreatetruecolor($tw, $th);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
            ob_start();
            imagepng($dst, null, 7);
            $png = ob_get_clean();
            $tkey = preg_replace('/\.[a-z0-9]+$/i', '', $key).'.thumb.png';
            $this->disk()->put($tkey, $png);
            return $tkey;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function probeDuration(string $local): ?float
    {
        if (! function_exists('shell_exec') || ! @shell_exec('command -v ffprobe')) {
            return null;
        }
        $out = @shell_exec('ffprobe -v error -show_entries format=duration -of default=nw=1:nk=1 '.escapeshellarg($local).' 2>/dev/null');
        return is_numeric(trim((string) $out)) ? (float) trim($out) : null;
    }

    private function authorizeAsset(Asset $a): void
    {
        $u = $this->user();
        $ok = $u->is_platform_admin || $u->is_curator || $u->roleIn($a->school_id) !== null;
        Access::ensure($ok, 'mengakses aset sekolah lain', $a);
    }

    public function file($assetId)
    {
        $a = Asset::withTrashed()->findOrFail($assetId);
        $this->authorizeAsset($a);
        if (! $this->disk()->exists($a->storage_key)) {
            abort(404, 'Berkas tidak ditemukan.');
        }
        return response()->file($this->disk()->path($a->storage_key), [
            'Content-Type' => $a->mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.addslashes($a->original_name).'"',
        ]);
    }

    public function thumb($assetId)
    {
        $a = Asset::withTrashed()->findOrFail($assetId);
        $this->authorizeAsset($a);
        $key = $a->thumb_key && $this->disk()->exists($a->thumb_key) ? $a->thumb_key : $a->storage_key;
        return response()->file($this->disk()->path($key), ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function update(Request $r, $assetId)
    {
        $a = Asset::findOrFail($assetId);
        $p = $this->editable($a->project_id ?? 0);
        $data = $r->validate([
            'alt_text' => 'nullable|string|max:500',
            'rights' => 'sometimes|in:milik_sendiri,izin_tertulis,lisensi_terbuka,domain_publik,kutipan_wajar,belum_jelas',
            'attribution' => 'nullable|string|max:2000',
            'duration_seconds' => 'nullable|numeric|min:0',
            'original_name' => 'sometimes|string|max:190',
        ]);
        $a->fill($data)->save();
        AuditEvent::log('aset_diubah', $a, ['project_id' => $p->id]);
        return ['asset' => $a->toClient()];
    }

    /** Ganti berkas aset dengan versi baru (rujukan di layar tetap). */
    public function replace(Request $r, $assetId)
    {
        $old = Asset::findOrFail($assetId);
        $this->editable($old->project_id ?? 0);
        $res = $this->upload($r, $old->project_id);
        $new = Asset::find($res['asset']['id']);
        if ($new->kind !== $old->kind) {
            $this->disk()->delete($new->storage_key);
            $new->forceDelete();
            abort(422, 'Jenis berkas pengganti harus sama ('.$old->kind.').');
        }
        // pindahkan isi berkas baru ke aset lama agar rujukan "asset:ID" tidak berubah
        $old->fill($new->only(['original_name', 'mime', 'ext', 'size', 'sha256', 'storage_key', 'thumb_key', 'width', 'height', 'duration_seconds', 'extracted_text']))->save();
        $new->forceDelete();
        AuditEvent::log('aset_diganti', $old, ['project_id' => $old->project_id]);
        return ['asset' => $old->toClient(), 'warning' => $res['warning']];
    }

    public function destroy($assetId)
    {
        $a = Asset::findOrFail($assetId);
        $p = $this->editable($a->project_id ?? 0);
        $usedAnywhere = Page::where('components', 'like', '%"asset:'.$a->id.'"%')->orWhere('background', 'like', '%"asset:'.$a->id.'"%')->exists();
        if ($usedAnywhere) {
            abort(422, 'Aset masih digunakan di layar. Hapus penggunaannya terlebih dahulu.');
        }
        AuditEvent::log('aset_dihapus', $a, ['project_id' => $p->id, 'name' => $a->original_name]);
        $a->delete(); // soft delete: berkas tetap untuk versi terkunci yang merujuknya
        return ['ok' => true];
    }
}
