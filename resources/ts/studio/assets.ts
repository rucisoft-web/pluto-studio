import { reactive } from 'vue';
import type { Asset } from '@/types';
import { get, upload } from '@/api';

export const assetStore = reactive({ projectId: 0, list: [] as Asset[], loaded: false });

export async function loadAssets(projectId: number, force = false) {
  if (assetStore.loaded && assetStore.projectId === projectId && !force) return;
  const r = await get<{ assets: Asset[] }>(`projects/${projectId}/assets`);
  assetStore.projectId = projectId;
  assetStore.list = r.assets;
  assetStore.loaded = true;
}

export function assetById(ref: string | null | undefined): Asset | undefined {
  const m = ref && /^asset:(\d+)$/.exec(ref);
  return m ? assetStore.list.find((a) => a.id === Number(m[1])) : undefined;
}

/** Ukur durasi & dimensi media di browser sebelum diunggah (server shared hosting jarang punya ffprobe). */
function probe(file: File): Promise<{ duration?: number; width?: number; height?: number }> {
  return new Promise((resolve) => {
    if (!/^(audio|video)\//.test(file.type)) return resolve({});
    const el = document.createElement(file.type.startsWith('video') ? 'video' : 'audio') as HTMLVideoElement;
    const url = URL.createObjectURL(file);
    const done = (v: any) => { URL.revokeObjectURL(url); resolve(v); };
    el.preload = 'metadata';
    el.onloadedmetadata = () => done({ duration: isFinite(el.duration) ? el.duration : undefined, width: (el as HTMLVideoElement).videoWidth || undefined, height: (el as HTMLVideoElement).videoHeight || undefined });
    el.onerror = () => done({});
    setTimeout(() => done({}), 8000);
    el.src = url;
  });
}

export async function uploadAsset(projectId: number, file: File, extra: Record<string, string> = {}, onProgress?: (p: number) => void): Promise<{ asset: Asset; warning: string | null }> {
  const meta = await probe(file);
  const fd = new FormData();
  fd.append('file', file);
  if (meta.duration) fd.append('duration', String(meta.duration));
  if (meta.width) fd.append('width', String(meta.width));
  if (meta.height) fd.append('height', String(meta.height));
  Object.entries(extra).forEach(([k, v]) => fd.append(k, v));
  const r = await upload(`projects/${projectId}/assets`, fd, onProgress);
  if (assetStore.projectId === projectId) assetStore.list.unshift(r.asset);
  return r;
}

export const resolveStudio = (ref: string | null | undefined): string | null => {
  if (!ref) return null;
  const m = /^asset:(\d+)$/.exec(ref);
  return m ? '/api/assets/' + m[1] + '/file' : null;
};
