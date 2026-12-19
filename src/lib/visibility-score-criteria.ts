import { __, sprintf } from './i18n';

export type VisibilityBreakdownKey =
  | 'frequency'
  | 'visit_type'
  | 'visit_count'
  | 'page_status'
  | 'url_type';

export interface VisibilityBreakdownSlice {
  score: number;
  weight: number;
  weighted_contribution?: number;
  details?: string;
}

export type VisibilityScoreBreakdownMap = Record<
  VisibilityBreakdownKey,
  VisibilityBreakdownSlice
>;

export interface VisibilityScoreCriterion {
  key: VisibilityBreakdownKey;
  label: string;
  shortLabel: string;
  description: string;
  score: number;
  weight: number;
  details: string;
}

const EMPTY_SLICE: VisibilityBreakdownSlice = { score: 0, weight: 0 };

function sliceOf(
  breakdown: Partial<VisibilityScoreBreakdownMap> | null | undefined,
  key: VisibilityBreakdownKey,
): VisibilityBreakdownSlice {
  const slice = breakdown?.[key];
  if (!slice || typeof slice.score !== 'number') {
    return EMPTY_SLICE;
  }
  return slice;
}

export function getVisibilityScoreCriteria(
  breakdown?: Partial<VisibilityScoreBreakdownMap> | null,
): VisibilityScoreCriterion[] {
  const defs: Array<
    Omit<VisibilityScoreCriterion, 'score' | 'weight' | 'details'>
  > = [
    {
      key: 'frequency',
      label: __('Crawl Frequency', 'llmagnet-llm-txt-generator'),
      shortLabel: __('Frequency', 'llmagnet-llm-txt-generator'),
      description: __(
        'How often AI bots visit your site. More frequent visits mean better visibility.',
        'llmagnet-llm-txt-generator',
      ),
    },
    {
      key: 'visit_type',
      label: __('Bot Quality', 'llmagnet-llm-txt-generator'),
      shortLabel: __('Quality', 'llmagnet-llm-txt-generator'),
      description: __(
        'Type of AI bots visiting. User-facing AI (ChatGPT, Perplexity) are valued higher.',
        'llmagnet-llm-txt-generator',
      ),
    },
    {
      key: 'visit_count',
      label: __('Traffic Volume', 'llmagnet-llm-txt-generator'),
      shortLabel: __('Volume', 'llmagnet-llm-txt-generator'),
      description: __(
        'Total number of bot visits in the analysis period.',
        'llmagnet-llm-txt-generator',
      ),
    },
    {
      key: 'page_status',
      label: __('Page Health', 'llmagnet-llm-txt-generator'),
      shortLabel: __('Health', 'llmagnet-llm-txt-generator'),
      description: __(
        'Whether crawled pages are still accessible and published.',
        'llmagnet-llm-txt-generator',
      ),
    },
    {
      key: 'url_type',
      label: __('Content Quality', 'llmagnet-llm-txt-generator'),
      shortLabel: __('Content', 'llmagnet-llm-txt-generator'),
      description: __(
        'Ratio of content pages vs technical/commercial pages being crawled.',
        'llmagnet-llm-txt-generator',
      ),
    },
  ];

  return defs.map((def) => {
    const slice = sliceOf(breakdown, def.key);
    return {
      ...def,
      score: Math.max(0, Math.min(100, Math.round(slice.score))),
      weight: slice.weight,
      details: typeof slice.details === 'string' ? slice.details : '',
    };
  });
}

export function formatCriterionWeight(weight: number): string {
  const percent = Math.round(weight * 100);
  // wp.i18n treats %% as a literal %; the identity fallback leaves %% in place.
  return sprintf(
    __('%d%% weight', 'llmagnet-llm-txt-generator'),
    percent,
  ).replace(`${percent}%%`, `${percent}%`);
}
