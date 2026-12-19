/**
 * The site's connection to an LLMagnet account (REST: llm-analytics/v1/platform/*).
 * The key never comes back from the server: the status says where the site
 * reports to and how the last report went, nothing more.
 */

export interface PlatformStatus {
  supported: boolean;
  connected: boolean;
  /** 'none' | 'connected' | 'rejected' (LLMagnet stopped accepting the key). */
  state: 'none' | 'connected' | 'rejected';
  host: string;
  connectedAt: number;
  lastSentAt: number;
  lastError: string;
  queued: number;
  pageCache: boolean;
}

const NS = 'llm-analytics/v1';

function apiRoot(): string {
  const root = (window as unknown as { wpApiSettings?: { root?: string } }).wpApiSettings?.root || '/wp-json/';
  return root.replace(/\/$/, '');
}

function nonce(): string {
  return (window as unknown as { wpApiSettings?: { nonce?: string } }).wpApiSettings?.nonce || '';
}

async function request(path: string, body?: Record<string, unknown>): Promise<PlatformStatus> {
  const res = await fetch(`${apiRoot()}/${NS}${path}`, {
    method: body ? 'POST' : 'GET',
    credentials: 'same-origin',
    headers: { 'X-WP-Nonce': nonce(), ...(body ? { 'Content-Type': 'application/json' } : {}) },
    ...(body ? { body: JSON.stringify(body) } : {}),
  });
  const data = (await res.json().catch(() => ({}))) as PlatformStatus & { message?: string };
  if (!res.ok) {
    throw new Error(typeof data?.message === 'string' && data.message ? data.message : `Request failed (${res.status})`);
  }
  return data;
}

export const getPlatformStatus = () => request('/platform/status');
export const connectPlatform = (code: string) => request('/platform/connect', { code });
export const disconnectPlatform = () => request('/platform/disconnect', {});
