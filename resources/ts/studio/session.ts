import { reactive } from 'vue';
import { get } from '@/api';

export interface Me {
  user: { id: number; name: string; email: string; is_platform_admin: boolean; is_curator: boolean; marketplace?: { url: string | null; connected: boolean; creator: string | null; connected_at: string | null }; memberships: { school_id: number; school: string; role: string; status: string }[] };
  ai_available: boolean;
  ai_model: string;
  subjects: string[];
  limits: { upload_max_mb: Record<string, number>; video_max_seconds: number; package_max_mb: number };
  statuses: Record<string, string>;
}

export const session = reactive({ me: null as Me | null });

export async function loadMe() {
  session.me = await get<Me>('me');
  return session.me;
}

export const ROLE: Record<string, string> = { admin_sekolah: 'Admin sekolah', guru: 'Guru', penelaah: 'Penelaah' };

export function activeSchools() {
  return (session.me?.user.memberships || []).filter((m) => m.status === 'aktif');
}
export function isReviewer() {
  return session.me?.user.is_platform_admin || activeSchools().some((m) => ['admin_sekolah', 'penelaah'].includes(m.role));
}
export function isSchoolAdmin() {
  return session.me?.user.is_platform_admin || activeSchools().some((m) => m.role === 'admin_sekolah');
}
