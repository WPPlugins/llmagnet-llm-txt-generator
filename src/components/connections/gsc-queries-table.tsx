import { useMemo, useState } from 'react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type { DashboardPayload } from './types';
import { __ } from '../../lib/i18n';

type QueryRow = NonNullable<DashboardPayload['gsc']>['queries'][number];
type SortKey = 'clicks' | 'impressions' | 'position';
type SortDir = 'asc' | 'desc';

interface GscQueriesTableProps {
  queries: QueryRow[];
}

const DEFAULT_DIR: Record<SortKey, SortDir> = {
  clicks: 'desc',
  impressions: 'desc',
  position: 'asc',
};

function compareRows(a: QueryRow, b: QueryRow, key: SortKey, dir: SortDir): number {
  const delta = a[key] - b[key];
  if (delta !== 0) {
    return dir === 'asc' ? delta : -delta;
  }
  return a.query.localeCompare(b.query);
}

function SortHeader({
  label,
  column,
  widthClass,
  active,
  direction,
  onSort,
}: {
  label: string;
  column: SortKey;
  widthClass: string;
  active: boolean;
  direction: SortDir;
  onSort: (column: SortKey) => void;
}) {
  const Icon = !active ? ArrowUpDown : direction === 'asc' ? ArrowUp : ArrowDown;
  const sortLabel =
    column === 'clicks'
      ? __('Sort by clicks', 'llmagnet-llm-txt-generator')
      : column === 'impressions'
        ? __('Sort by impressions', 'llmagnet-llm-txt-generator')
        : __('Sort by position', 'llmagnet-llm-txt-generator');

  return (
    <th
      className={`pb-2 font-semibold ${widthClass}`}
      aria-sort={active ? (direction === 'asc' ? 'ascending' : 'descending') : 'none'}
    >
      <button
        type="button"
        className="inline-flex items-center gap-1 bg-transparent border-none p-0 cursor-pointer text-inherit uppercase font-semibold"
        onClick={() => onSort(column)}
        aria-label={sortLabel}
      >
        {label}
        <Icon className={`h-3 w-3 ${active ? 'text-gray-700' : 'text-gray-400'}`} aria-hidden />
      </button>
    </th>
  );
}

export function GscQueriesTable({ queries }: GscQueriesTableProps) {
  const [sortKey, setSortKey] = useState<SortKey>('clicks');
  const [sortDir, setSortDir] = useState<SortDir>(DEFAULT_DIR.clicks);

  const rows = useMemo(
    () => [...queries].sort((a, b) => compareRows(a, b, sortKey, sortDir)),
    [queries, sortKey, sortDir],
  );

  const onSort = (column: SortKey) => {
    if (column === sortKey) {
      setSortDir((prev) => (prev === 'asc' ? 'desc' : 'asc'));
      return;
    }
    setSortKey(column);
    setSortDir(DEFAULT_DIR[column]);
  };

  return (
    <table className="w-full table-fixed text-sm">
      <thead>
        <tr className="text-left text-gray-400 text-xs uppercase">
          <th className="pb-2 font-semibold w-[38%]">{__('Query', 'llmagnet-llm-txt-generator')}</th>
          <SortHeader
            label={__('Clicks', 'llmagnet-llm-txt-generator')}
            column="clicks"
            widthClass="w-[14%]"
            active={sortKey === 'clicks'}
            direction={sortDir}
            onSort={onSort}
          />
          <SortHeader
            label={__('Impr.', 'llmagnet-llm-txt-generator')}
            column="impressions"
            widthClass="w-[14%]"
            active={sortKey === 'impressions'}
            direction={sortDir}
            onSort={onSort}
          />
          <SortHeader
            label={__('Pos', 'llmagnet-llm-txt-generator')}
            column="position"
            widthClass="w-[12%]"
            active={sortKey === 'position'}
            direction={sortDir}
            onSort={onSort}
          />
          <th className="pb-2 font-semibold w-[22%]">{__('Note', 'llmagnet-llm-txt-generator')}</th>
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={row.query} className="border-t border-gray-100">
            <td className="py-2 text-gray-800 truncate pr-2" title={row.query}>
              {row.query}
            </td>
            <td className="py-2 tabular-nums">{row.clicks}</td>
            <td className="py-2 text-gray-500 tabular-nums">
              {row.impressions >= 1000 ? `${(row.impressions / 1000).toFixed(1)}k` : row.impressions}
            </td>
            <td className={`py-2 tabular-nums ${row.position < 10 ? 'text-green-600' : ''}`}>
              {row.position}
            </td>
            <td className="py-2 truncate">
              {row.note ? (
                <span className="inline-flex max-w-full truncate text-[10px] font-semibold uppercase tracking-wide bg-[#EDE9FE] text-[#5B21B6] px-2 py-0.5 rounded-full">
                  {row.note}
                </span>
              ) : null}
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
