import { useEffect, useState } from 'react';

/** Per-menu-item: feature start (UTC) and how long the "NEW" chip is shown at most. */
export type NavNewBadgeRelease = {
  /** ISO date `YYYY-MM-DD` — chip window starts at start of this day UTC */
  startedOnUtc: string;
  ttlDays: number;
};

const RELEASES: Record<string, NavNewBadgeRelease> = {
  'llmagnet-ai-seo-agent-ready': {
    startedOnUtc: '2026-06-12',
    ttlDays: 40,
  },
  'llmagnet-ai-seo-mcp': {
    startedOnUtc: '2026-06-12',
    ttlDays: 40,
  },
  'llmagnet-ai-seo-connections': {
    startedOnUtc: '2026-09-10',
    ttlDays: 60,
  },
};

function storageKey(slug: string): string {
  return `llmagnet_nav_new_seen_${slug}`;
}

function parseStartUtcMs(startedOnUtc: string): number {
  return Date.parse(`${startedOnUtc}T00:00:00.000Z`);
}

export function navNewBadgeExpiresAtMs(release: NavNewBadgeRelease): number {
  return parseStartUtcMs(release.startedOnUtc) + release.ttlDays * 86_400_000;
}

/**
 * Whether to show the "NEW" chip for this nav slug: within TTL, user has not visited
 * the page yet (localStorage), and we are not currently on that page (or we clear on visit).
 */
export function useNavNewBadge(slug: string, currentPage: string): boolean {
  const release = RELEASES[slug];

  const [dismissed, setDismissed] = useState(() => {
    if (!release) return true;
    if (Date.now() >= navNewBadgeExpiresAtMs(release)) return true;
    if (currentPage === slug) return true;
    try {
      return localStorage.getItem(storageKey(slug)) === '1';
    } catch {
      return false;
    }
  });

  useEffect(() => {
    if (!release) return;
    if (Date.now() >= navNewBadgeExpiresAtMs(release)) return;
    if (currentPage !== slug) return;
    try {
      localStorage.setItem(storageKey(slug), '1');
    } catch {
      /* ignore quota / private mode */
    }
    setDismissed(true);
  }, [currentPage, slug, release]);

  if (!release) return false;
  if (Date.now() >= navNewBadgeExpiresAtMs(release)) return false;
  return !dismissed;
}
