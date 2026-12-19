import { memo, useMemo } from 'react';
import {
  ResponsiveContainer,
  ComposedChart,
  CartesianGrid,
  Line,
  Area,
  XAxis,
  YAxis,
  Tooltip,
} from 'recharts';
import { __, sprintf } from '../../lib/i18n';

interface SeriesPoint {
  date: string;
  ai: number;
  other: number;
}

interface TrafficChartProps {
  series: SeriesPoint[];
  showOther?: boolean;
}

function formatDayLabel(dateStr: string): string {
  const d = new Date(`${dateStr}T12:00:00`);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

function formatK(n: number): string {
  if (n >= 1000) return `${Math.round(n / 1000)}K`;
  return String(n);
}

interface TooltipProps {
  active?: boolean;
  payload?: Array<{ dataKey: string; value: number; color: string }>;
  label?: string;
}

function ChartTooltip({ active, payload, label }: TooltipProps) {
  if (!active || !payload?.length) return null;
  const ai = payload.find((p) => p.dataKey === 'ai');
  const other = payload.find((p) => p.dataKey === 'other');

  return (
    <div
      className="rounded-2xl bg-white/95 px-4 py-3 shadow-[0_20px_60px_rgba(0,0,0,0.15)] backdrop-blur"
      style={{ minWidth: 90 }}
    >
      {label && <p className="text-xs text-gray-500 m-0 mb-1">{label}</p>}
      {ai != null && (
        <p className="text-sm font-semibold text-gray-900 m-0">
          {sprintf(__('%s AI referrals', 'llmagnet-llm-txt-generator'), formatK(ai.value))}
        </p>
      )}
      {other != null && (
        <p className="text-sm text-gray-600 m-0 mt-0.5">
          {sprintf(__('%s other referrals', 'llmagnet-llm-txt-generator'), formatK(other.value))}
        </p>
      )}
    </div>
  );
}

export const ConnectionsTrafficChart = memo(function ConnectionsTrafficChart({
  series,
  showOther = false,
}: TrafficChartProps) {
  const chartData = useMemo(
    () =>
      series.map((point) => ({
        ...point,
        day: formatDayLabel(point.date),
      })),
    [series],
  );

  if (!chartData.length) return null;

  return (
    <div className="h-[180px] w-full">
      <ResponsiveContainer width="100%" height="100%">
        <ComposedChart data={chartData} margin={{ top: 8, right: 12, left: 0, bottom: 0 }}>
          <defs>
            <linearGradient id="connAiFill" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="rgba(124, 58, 237, 0.35)" />
              <stop offset="100%" stopColor="rgba(124, 58, 237, 0)" />
            </linearGradient>
          </defs>

          <CartesianGrid stroke="#e5e7eb" horizontal vertical={false} />

          <XAxis
            dataKey="day"
            axisLine={false}
            tickLine={false}
            tick={{ fill: 'rgba(0,0,0,0.35)', fontSize: 11 }}
            dy={8}
            interval="preserveStartEnd"
          />
          <YAxis
            axisLine={false}
            tickLine={false}
            tick={{ fill: 'rgba(0,0,0,0.35)', fontSize: 11 }}
            tickFormatter={formatK}
            width={36}
          />

          <Tooltip content={<ChartTooltip />} cursor={{ stroke: 'rgba(124, 58, 237, 0.2)', strokeWidth: 1 }} />

          <Area
            type="monotone"
            dataKey="ai"
            fill="url(#connAiFill)"
            stroke="none"
            isAnimationActive={false}
          />

          <Line
            type="monotone"
            dataKey="ai"
            stroke="#7c3aed"
            strokeWidth={3}
            dot={false}
            activeDot={{ r: 5, fill: '#7c3aed', stroke: '#fff', strokeWidth: 2 }}
            isAnimationActive={false}
          />

          {showOther && (
            <Line
              type="monotone"
              dataKey="other"
              stroke="#D588FC"
              strokeWidth={2}
              strokeDasharray="5 4"
              dot={false}
              activeDot={{ r: 4, fill: '#D588FC', stroke: '#fff', strokeWidth: 2 }}
              isAnimationActive={false}
            />
          )}
        </ComposedChart>
      </ResponsiveContainer>
    </div>
  );
});
