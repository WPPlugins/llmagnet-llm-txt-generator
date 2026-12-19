import { ScoreBadge } from './score-badge';
import { ScoreBar, ScoreGauge, ScoreScaleLegend } from './score-gauge';
import {
  ReadinessRecommendationsList,
  type ReadinessRecommendation,
} from './readiness-recommendations-list';
import { __ } from '../lib/i18n';

export interface VisibilityScoreCardData {
  score: number;
  bot_visibility: { score: number };
  content_quality: { score: number };
  recommendations: ReadinessRecommendation[] | string[];
}

interface VisibilityScoreCardProps {
  score: VisibilityScoreCardData;
  title: string;
  botVisibilityInfo: string;
  contentQualityInfo: string;
  overallInfo: string;
}

export function VisibilityScoreCard({
  score,
  title,
  botVisibilityInfo,
  contentQualityInfo,
  overallInfo,
}: VisibilityScoreCardProps) {
  return (
    <section className="overflow-hidden rounded-md border border-gray-200 bg-white shadow-sm">
      <div className="p-5">
        <div className="flex flex-wrap items-start gap-5">
          <ScoreGauge
            score={score.score}
            size="hero"
            className="shrink-0"
          />

          <div className="min-w-[200px] flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="text-base font-semibold text-gray-900">{title}</h3>
              <ScoreBadge score={score.score} size="sm" />
            </div>
            <p className="mt-1 text-xs leading-relaxed text-gray-500">{overallInfo}</p>

            <div className="mt-4 space-y-3">
              <ScoreBar
                label={__('Bot Visibility', 'llmagnet-llm-txt-generator')}
                score={score.bot_visibility.score}
                infoText={botVisibilityInfo}
              />
              <ScoreBar
                label={__('Content Quality', 'llmagnet-llm-txt-generator')}
                score={score.content_quality.score}
                infoText={contentQualityInfo}
              />
            </div>
          </div>
        </div>

        <ScoreScaleLegend className="mt-4 border-t border-gray-100 pt-4" />
      </div>

      <ReadinessRecommendationsList
        items={score.recommendations}
        limit={5}
        className="border-t border-gray-100 bg-gray-50 px-5 py-4"
      />
    </section>
  );
}
