import { useEffect, useRef, useCallback } from 'react';
import { sanitizeHtml } from '../utils/sanitize-html';
import { useFocusTrap } from '../hooks/use-focus-trap';
import { useScrollLock } from '../hooks/use-scroll-lock';
import { __, sprintf } from '../lib/i18n';
import { Button } from '@/components/ui/button';
import {
  trackNewsFeedOpened,
  trackNewsFeedClosed,
  trackNewsFeedCtaClicked,
  trackNewsFeedLinkClicked,
  trackNewsFeedScrolled,
} from '../lib/mixpanel';

/** Single condition object inside a conditions group. */
export interface NewsCondition {
  type: 'plugin' | 'plan' | string;
  /** == (default) or != */
  operator?: '==' | '!=';
  /** plugin type: WordPress plugin file path, e.g. "elementor-pro/elementor-pro.php" */
  plugin?: string;
  /** plan type: plan slug to compare against, e.g. "pro" */
  value?: string;
}

/**
 * Elementor-style notification (see llmagnet-wp-news JSON). Legacy `body`/`date` still supported.
 * `conditions` are evaluated only on the server (see class-news-feed.php); they are not sent to the browser.
 */
export interface NewsItem {
  id?: string;
  title: string;
  description?: string;
  imageSrc?: string;
  chipTags?: string[];
  topic?: string;
  chipPlan?: string;
  cta?: string;
  ctaLink?: string;
  /** True when ctaLink was resolved from a {{URL}} template — open in same tab. */
  ctaLinkInternal?: boolean;
  link?: string;
  /** True when link was resolved from a {{URL}} template — open in same tab. */
  linkInternal?: boolean;
  readMoreText?: string;
  /** Legacy */
  body?: string;
  date?: string;
  /**
   * Visibility conditions evaluated server-side (PHP).
   * Outer array = OR, inner array = AND.
   * Items received by the client have already been filtered.
   */
  conditions?: NewsCondition[][];
}

interface NewsDrawerProps {
  isOpen: boolean;
  onClose: () => void;
  items: NewsItem[];
  loading: boolean;
  error: string | null;
  feedVersion: string;
  lastUpdated?: string;
  configured: boolean;
  onMarkSeen: (version: string) => void;
}

const STORAGE_KEY = 'llmagnet_news_last_seen_feed_version';

export function getLastSeenFeedVersion(): string {
  try {
    return localStorage.getItem(STORAGE_KEY) || '';
  } catch {
    return '';
  }
}

export function setLastSeenFeedVersion(version: string) {
  try {
    if (version) localStorage.setItem(STORAGE_KEY, version);
  } catch {
    /* ignore */
  }
}

function formatLastUpdated(iso: string): string {
  try {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleDateString(undefined, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    });
  } catch {
    return iso;
  }
}

const SCROLL_MILESTONES = [25, 50, 75, 100];

export function NewsDrawer({
  isOpen,
  onClose,
  items,
  loading,
  error,
  feedVersion,
  lastUpdated,
  configured,
  onMarkSeen,
}: NewsDrawerProps) {
  const scrollContainerRef = useRef<HTMLDivElement>(null);
  const drawerRef = useRef<HTMLDivElement>(null);
  const firedMilestonesRef = useRef<Set<number>>(new Set());

  useFocusTrap(drawerRef, {
    active: isOpen,
    onEscape: () => {
      trackNewsFeedClosed('escape', feedVersion);
      onClose();
    },
  });

  useScrollLock(isOpen);

  useEffect(() => {
    if (isOpen) {
      firedMilestonesRef.current = new Set();
      if (feedVersion) {
        onMarkSeen(feedVersion);
        setLastSeenFeedVersion(feedVersion);
      }
      trackNewsFeedOpened(items.length, feedVersion);
    }
  }, [isOpen, feedVersion, onMarkSeen, items.length]);

  const handleScrollDepth = useCallback(() => {
    const el = scrollContainerRef.current;
    if (!el) return;
    const scrollable = el.scrollHeight - el.clientHeight;
    if (scrollable <= 0) return;
    const pct = Math.round((el.scrollTop / scrollable) * 100);
    for (const milestone of SCROLL_MILESTONES) {
      if (pct >= milestone && !firedMilestonesRef.current.has(milestone)) {
        firedMilestonesRef.current.add(milestone);
        trackNewsFeedScrolled(milestone, feedVersion);
      }
    }
  }, [feedVersion]);

  useEffect(() => {
    const el = scrollContainerRef.current;
    if (!el || !isOpen) return;
    el.addEventListener('scroll', handleScrollDepth, { passive: true });
    return () => el.removeEventListener('scroll', handleScrollDepth);
  }, [isOpen, handleScrollDepth]);

  if (!isOpen) return null;

  return (
    <>
      <div
        className="fixed inset-0 bg-black/50 z-[9998]"
        onClick={() => {
          trackNewsFeedClosed('backdrop', feedVersion);
          onClose();
        }}
        style={{ backdropFilter: 'blur(2px)' }}
        aria-hidden
      />
      <div
        ref={drawerRef}
        className="llmagnet-side-drawer z-[9999] flex h-[100dvh] max-h-[100dvh] w-[min(440px,100vw)] flex-col overflow-hidden bg-white shadow-2xl"
        role="dialog"
        aria-modal
        aria-labelledby="llmagnet-news-title"
      >
        <div
          className="shrink-0 border-b border-gray-200 bg-white px-4 py-3 shadow-sm flex items-center justify-between z-10"
          style={{ paddingTop: '50px' }}
        >
          <div>
            <h2 id="llmagnet-news-title" className="text-lg font-semibold text-gray-900">
              {__('News & updates', 'llmagnet-llm-txt-generator')}
            </h2>
            {lastUpdated && (
              <p className="text-xs text-gray-500 mt-0.5">
                {sprintf(
                  /* translators: %s: formatted date. */
                  __('Updated %s', 'llmagnet-llm-txt-generator'),
                  formatLastUpdated(lastUpdated)
                )}
              </p>
            )}
          </div>
          <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            onClick={() => {
              trackNewsFeedClosed('button', feedVersion);
              onClose();
            }}
            aria-label={__('Close news drawer', 'llmagnet-llm-txt-generator')}
          >
            <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
            </svg>
          </Button>
        </div>

        <div
          ref={scrollContainerRef}
          className="min-h-0 flex-1 overflow-y-auto overscroll-y-contain px-4 py-4"
        >
          {!configured && !loading && (
            <p className="text-sm text-gray-600">
              {__('News feed is not available. Check your connection or', 'llmagnet-llm-txt-generator')}{' '}
              <code className="text-xs bg-gray-100 px-1 rounded">LLMAGNET_NEWS_JSON_URL</code>{' '}
              {__('in', 'llmagnet-llm-txt-generator')}{' '}
              <code className="text-xs bg-gray-100 px-1 rounded">wp-config.php</code>.
            </p>
          )}

          {loading && (
            <div className="space-y-3 animate-pulse">
              <div className="h-4 bg-gray-200 rounded w-3/4" />
              <div className="h-36 bg-gray-100 rounded-xl" />
              <div className="h-4 bg-gray-200 rounded w-1/2" />
              <div className="h-20 bg-gray-100 rounded-xl" />
            </div>
          )}

          {error && !loading && (
            <div className="text-sm text-red-600 bg-red-50 border border-red-100 rounded-lg p-3">{error}</div>
          )}

          {!loading && !error && configured && items.length === 0 && (
            <p className="text-sm text-gray-500">{__('No announcements right now.', 'llmagnet-llm-txt-generator')}</p>
          )}

          {!loading && items.length > 0 && (
            <ul className="space-y-5">
              {items.map((item, i) => (
                <li
                  key={item.id ? `${item.id}-${i}` : `news-${i}`}
                  className="border border-gray-100 rounded-xl overflow-hidden bg-gray-50/60 shadow-sm"
                >
                  <div className="p-4 space-y-2">
                    {item.topic && (
                      <p className="text-xs font-medium text-gray-500 uppercase tracking-wide">{item.topic}</p>
                    )}
                    <h3 className="text-sm font-semibold text-gray-900 leading-snug">{item.title || __('Update', 'llmagnet-llm-txt-generator')}</h3>
                  </div>
                  {item.imageSrc && (
                    <div className="w-full aspect-[16/9] max-h-[200px] overflow-hidden" style={{ borderRadius: 14 }}>
                      <img
                        src={item.imageSrc}
                        alt=""
                        className="w-full h-full object-cover object-center"
                        loading="lazy"
                        onError={(e) => {
                          (e.target as HTMLImageElement).style.display = 'none';
                        }}
                      />
                    </div>
                  )}
                  <div className="p-4 space-y-2">
                    <div className="flex flex-wrap items-center gap-1.5">
                      {item.chipPlan && (
                        <span className="text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-full bg-amber-100 text-amber-900">
                          {item.chipPlan}
                        </span>
                      )}
                      {(item.chipTags || []).map((tag) => (
                        <span
                          key={tag}
                          style={{
                            paddingLeft: 10,
                            paddingRight: 10,
                            paddingTop: 6,
                            paddingBottom: 6,
                            background: '#e8e2e7',
                            boxShadow: '0px 4px 4px rgba(255, 255, 255, 0.30) inset, 0px 1px 2px rgba(0, 0, 0, 0.10)',
                            borderRadius: 99,
                            outline: '1px rgba(255, 255, 255, 0.30) solid',
                            outlineOffset: '-1px',
                            backdropFilter: 'blur(6px)',
                            display: 'inline-flex',
                            justifyContent: 'center',
                            alignItems: 'center',
                            color: '#1B0C27',
                            fontSize: 11,
                            fontFamily: 'General Sans',
                            fontWeight: '400',
                            textTransform: 'uppercase',
                            lineHeight: '16px',
                            wordWrap: 'break-word',
                          }}
                        >
                          {tag}
                        </span>
                      ))}
                    </div>
                    {item.description && (
                      <p className="text-sm text-gray-600 leading-relaxed">{item.description}</p>
                    )}
                    {item.body && !item.description && (
                      <div
                        className="text-sm text-gray-600 prose prose-sm max-w-none"
                        dangerouslySetInnerHTML={{ __html: sanitizeHtml(item.body || '') }}
                      />
                    )}
                    {item.date && (
                      <time className="text-xs text-gray-400 block">{item.date}</time>
                    )}
                    <div className="flex flex-wrap items-center gap-3 pt-1">
                      {item.cta && item.ctaLink && (
                        <a
                          href={item.ctaLink}
                          target={item.ctaLinkInternal ? '_self' : '_blank'}
                          rel={item.ctaLinkInternal ? undefined : 'noopener noreferrer'}
                          style={{
                            display: 'inline-flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            paddingLeft: 20,
                            paddingRight: 20,
                            paddingTop: 10,
                            paddingBottom: 10,
                            background: 'linear-gradient(197deg, #311646 0%, #261136 100%)',
                            boxShadow: '0px 2px 4px rgba(0, 0, 0, 0.10), 0px 2px 4px rgba(255, 255, 255, 0.40) inset',
                            borderRadius: 14.25,
                            backdropFilter: 'blur(6px)',
                            color: 'white',
                            fontSize: 16,
                            fontFamily: 'General Sans',
                            fontWeight: '500',
                            lineHeight: '26px',
                            textDecoration: 'none',
                          }}
                          onClick={() =>
                            trackNewsFeedCtaClicked(
                              item.id ?? String(i),
                              item.title,
                              item.cta!,
                              item.ctaLink!,
                              item.ctaLinkInternal ?? false,
                            )
                          }
                        >
                          {item.cta}
                        </a>
                      )}
                      {item.link && (
                        <a
                          href={item.link}
                          target={item.linkInternal ? '_self' : '_blank'}
                          rel={item.linkInternal ? undefined : 'noopener noreferrer'}
                          className="inline-flex items-center text-sm font-medium text-purple-600 hover:text-purple-800"
                          onClick={() =>
                            trackNewsFeedLinkClicked(
                              item.id ?? String(i),
                              item.title,
                              item.readMoreText || 'Read more',
                              item.link!,
                              item.linkInternal ?? false,
                            )
                          }
                        >
                          {item.readMoreText || __('Read more', 'llmagnet-llm-txt-generator')}
                        </a>
                      )}
                    </div>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
    </>
  );
}
