import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { Star, ChevronRight, Users, LifeBuoy, ClipboardList } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { FeedbackModal } from './feedback-modal';
import { cn } from '@/lib/utils';
import { __, sprintf } from '../lib/i18n';
import {
  initMixpanel,
  setTelemetryConsent,
  trackFeedbackOpened,
  trackOverviewStarRating,
  type AnalyticsData,
} from '../lib/mixpanel';

const WP_REVIEW_URL =
  'https://wordpress.org/support/plugin/llmagnet-llm-txt-generator/reviews/#new-post';
const CHECKLIST_URL = 'https://ai-visibility.llmagnet.com';
const COMMUNITY_URL = 'https://www.reddit.com/r/LLMagnet_AISEO/';

async function saveOverviewStarRating(rating: number): Promise<void> {
  const root = window.wpApiSettings?.root?.replace(/\/$/, '') || '';
  const nonce = window.wpApiSettings?.nonce || '';
  if (!root || !nonce) {
    return;
  }

  try {
    await fetch(`${root}/llm-analytics/v1/overview/star-rating`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': nonce,
      },
      credentials: 'same-origin',
      body: JSON.stringify({ rating }),
    });
  } catch (error) {
    console.error('[LLMagnet] Failed to save overview star rating', error);
  }
}

interface ConnectRowProps {
  icon: React.ReactNode;
  label: string;
  onClick?: () => void;
  href?: string;
  className?: string;
}

function ConnectRow({ icon, label, onClick, href, className }: ConnectRowProps) {
  const rowClassName = cn(
    'h-auto w-full justify-start gap-3 rounded-lg border-0 bg-transparent px-0 py-2 font-normal text-gray-800 shadow-none hover:bg-gray-50 hover:text-gray-800 focus-visible:ring-2 focus-visible:ring-[#9333ea] focus-visible:ring-offset-1',
    className,
  );

  const content = (
    <>
      <span className="flex h-9 w-9 shrink-0 items-center justify-center text-[#1B0C27]">{icon}</span>
      <span className="min-w-0 flex-1 text-left text-sm font-medium text-gray-800 no-underline">{label}</span>
      <ChevronRight className="h-4 w-4 shrink-0 text-gray-400" strokeWidth={2} aria-hidden />
    </>
  );

  if (href) {
    return (
      <Button variant="ghost" className={rowClassName} asChild>
        <a
          href={href}
          target="_blank"
          rel="noopener noreferrer"
          className="no-underline hover:no-underline"
        >
          {content}
        </a>
      </Button>
    );
  }

  return (
    <Button
      type="button"
      variant="ghost"
      className={rowClassName}
      onClick={(event) => {
        event.preventDefault();
        onClick?.();
      }}
    >
      {content}
    </Button>
  );
}

function ConnectWithUsCard({ onOpenFeedback }: { onOpenFeedback: () => void }) {
  return (
    <div className="border border-gray-200 bg-white p-5 shadow-sm">
      <h3 className="text-base font-semibold text-gray-900">
        {__('Connect with us', 'llmagnet-llm-txt-generator')}
      </h3>

      <div className="mt-4 space-y-1">
        <ConnectRow
          icon={<Users className="h-5 w-5" strokeWidth={1.75} aria-hidden />}
          label={__('Join community', 'llmagnet-llm-txt-generator')}
          href={COMMUNITY_URL}
        />
        <ConnectRow
          icon={<LifeBuoy className="h-5 w-5" strokeWidth={1.75} aria-hidden />}
          label={__('Need help? Raise a ticket', 'llmagnet-llm-txt-generator')}
          onClick={onOpenFeedback}
          className="rounded-none border-x-0 border-y border-gray-200"
        />
        <ConnectRow
          icon={<ClipboardList className="h-5 w-5" strokeWidth={1.75} aria-hidden />}
          label={__('Optimization Checklist', 'llmagnet-llm-txt-generator')}
          href={CHECKLIST_URL}
        />
      </div>
    </div>
  );
}

function ReviewStarsCard({
  initialRating = 0,
  telemetryOptIn = false,
  onOpenFeedback,
}: {
  initialRating?: number;
  telemetryOptIn?: boolean;
  onOpenFeedback: () => void;
}) {
  const [selectedRating, setSelectedRating] = useState(initialRating);
  const [hoveredStar, setHoveredStar] = useState(0);

  useEffect(() => {
    setSelectedRating(initialRating);
  }, [initialRating]);

  const handleStarClick = (rating: number) => {
    setSelectedRating(rating);
    void saveOverviewStarRating(rating);

    const afterTrack = () => {
      if (rating <= 3) {
        onOpenFeedback();
        return;
      }
      window.open(WP_REVIEW_URL, '_blank', 'noopener,noreferrer');
    };

    if (telemetryOptIn) {
      setTelemetryConsent(true);
    }
    trackOverviewStarRating(rating, afterTrack);
  };

  const activeRating = hoveredStar || selectedRating;

  return (
    <div className="border border-gray-200 bg-white p-5 shadow-sm">
      <h3 className="text-base font-semibold text-gray-900">
        {__('Loving LLMagnet so far?', 'llmagnet-llm-txt-generator')}
      </h3>
      <p className="mt-2 text-sm leading-relaxed text-gray-500">
        {__(
          'A short review on WordPress.org keeps the team motivated to ship the next update.',
          'llmagnet-llm-txt-generator',
        )}
      </p>

      <div
        className="mt-5 flex items-center gap-2"
        role="group"
        aria-label={__('Rate LLMagnet', 'llmagnet-llm-txt-generator')}
        onMouseLeave={() => setHoveredStar(0)}
      >
        {Array.from({ length: 5 }, (_, index) => {
          const starValue = index + 1;
          const isFilled = starValue <= activeRating;
          return (
            <Button
              key={starValue}
              type="button"
              variant="ghost"
              size="icon-sm"
              className="border-0 bg-transparent shadow-none hover:bg-gray-100"
              aria-label={sprintf(
                /* translators: %d: star rating from 1 to 5 */
                __('%d stars', 'llmagnet-llm-txt-generator'),
                starValue,
              )}
              onMouseEnter={() => setHoveredStar(starValue)}
              onFocus={() => setHoveredStar(starValue)}
              onBlur={() => setHoveredStar(0)}
              onClick={() => handleStarClick(starValue)}
            >
              <Star
                className={`h-8 w-8 transition-colors ${
                  isFilled
                    ? 'fill-[#F59E0B] text-[#F59E0B]'
                    : 'fill-transparent text-gray-300'
                }`}
                strokeWidth={1.25}
                aria-hidden
              />
            </Button>
          );
        })}
      </div>

      {!telemetryOptIn && (
        <p className="mt-3 text-xs leading-relaxed text-amber-700 bg-amber-50 border border-amber-100 rounded-md px-3 py-2">
          {__(
            'Usage analytics is off, so Mixpanel events (including this rating) are not sent. Your star rating is still saved.',
            'llmagnet-llm-txt-generator',
          )}{' '}
          <a
            href="/wp-admin/admin.php?page=llmagnet-ai-seo-system-information"
            className="font-medium text-[#9333ea] hover:underline"
          >
            {__('Enable in System Information', 'llmagnet-llm-txt-generator')}
          </a>
        </p>
      )}
    </div>
  );
}

export function OverviewEngagementCards({
  initialStarRating = 0,
  telemetryOptIn = false,
  analyticsData,
}: {
  initialStarRating?: number;
  telemetryOptIn?: boolean;
  analyticsData?: AnalyticsData;
}) {
  const [feedbackOpen, setFeedbackOpen] = useState(false);

  useEffect(() => {
    initMixpanel({ analyticsData });
    if (telemetryOptIn) {
      setTelemetryConsent(true);
    }
  }, [analyticsData, telemetryOptIn]);

  const openFeedback = () => {
    trackFeedbackOpened(__('Overview', 'llmagnet-llm-txt-generator'), 'expanded');
    setFeedbackOpen(true);
  };

  return (
    <>
      <div className="flex h-full flex-col items-start justify-between gap-4">
        <ConnectWithUsCard onOpenFeedback={openFeedback} />
        <ReviewStarsCard
          initialRating={initialStarRating}
          telemetryOptIn={telemetryOptIn}
          onOpenFeedback={openFeedback}
        />
      </div>
      {createPortal(
        <FeedbackModal open={feedbackOpen} onClose={() => setFeedbackOpen(false)} />,
        document.body,
      )}
    </>
  );
}
