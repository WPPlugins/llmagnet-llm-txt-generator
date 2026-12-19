import {
  PolarAngleAxis,
  PolarGrid,
  PolarRadiusAxis,
  Radar,
  RadarChart,
  ResponsiveContainer,
  Tooltip,
} from 'recharts';
import { __, sprintf } from '../lib/i18n';
import {
  formatCriterionWeight,
  getVisibilityScoreCriteria,
  type VisibilityScoreBreakdownMap,
  type VisibilityScoreCriterion,
} from '../lib/visibility-score-criteria';

interface VisibilityScoreRadarProps {
  breakdown: VisibilityScoreBreakdownMap;
}

interface RadarTooltipProps {
  active?: boolean;
  payload?: Array<{ payload: VisibilityScoreCriterion }>;
}

function RadarPointTooltip({ active, payload }: RadarTooltipProps) {
  if (!active || !payload?.[0]?.payload) {
    return null;
  }

  const item = payload[0].payload;

  return (
    <div className="max-w-[220px] rounded-lg border border-gray-200 bg-white px-3 py-2.5 shadow-lg">
      <div className="flex items-baseline justify-between gap-3">
        <span className="text-sm font-semibold text-gray-900">{item.label}</span>
        <span className="shrink-0 text-sm font-bold text-[#7C3AED]">
          {sprintf(
            /* translators: 1: criterion score */
            __('%d/100', 'llmagnet-llm-txt-generator'),
            item.score,
          )}
        </span>
      </div>
      <p className="mt-0.5 text-[11px] text-gray-400">{formatCriterionWeight(item.weight)}</p>
      <p className="mt-1.5 text-xs leading-relaxed text-gray-600">{item.description}</p>
    </div>
  );
}

export function VisibilityScoreRadar({ breakdown }: VisibilityScoreRadarProps) {
  const criteria = getVisibilityScoreCriteria(breakdown);

  return (
    <div
      className="h-full w-full"
      role="img"
      aria-label={__('Visibility score breakdown chart', 'llmagnet-llm-txt-generator')}
    >
      <ResponsiveContainer width="100%" height="100%">
        <RadarChart
          cx="50%"
          cy="50%"
          outerRadius="80%"
          data={criteria}
          margin={{ top: 12, right: 20, bottom: 12, left: 20 }}
        >
          <PolarGrid stroke="#6b7280" strokeWidth={1.25} radialLines />
          <PolarRadiusAxis domain={[0, 100]} tick={false} axisLine={false} />
          <PolarAngleAxis
            dataKey="shortLabel"
            tick={{ fill: '#111827', fontSize: 13, fontWeight: 700 }}
          />
          <Radar
            name={__('Score', 'llmagnet-llm-txt-generator')}
            dataKey="score"
            stroke="#7C3AED"
            fill="#7C3AED"
            fillOpacity={0.22}
            strokeWidth={2}
            isAnimationActive={false}
            dot={{ r: 4, fill: '#7C3AED', stroke: '#ffffff', strokeWidth: 2 }}
            activeDot={{ r: 6, fill: '#7C3AED', stroke: '#ffffff', strokeWidth: 2 }}
          />
          <Tooltip
            content={<RadarPointTooltip />}
            wrapperStyle={{ zIndex: 20, outline: 'none' }}
            allowEscapeViewBox={{ x: true, y: true }}
          />
        </RadarChart>
      </ResponsiveContainer>
    </div>
  );
}
