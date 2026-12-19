import type { DashboardPayload, SourceStatus } from './types';
import { __ } from '../../lib/i18n';
import { ConnectionsTrafficChart } from './traffic-chart';
import { GscQueriesTable } from './gsc-queries-table';

interface DashboardPanelProps {
  dashboard: DashboardPayload | null;
  ga4: SourceStatus;
  gsc: SourceStatus;
  loading: boolean;
  onConnectGsc: () => void;
}

function KpiCard({
  label,
  value,
  delta,
  note,
  muted,
  action,
}: {
  label: string;
  value: string | number;
  delta?: string;
  note?: string;
  muted?: boolean;
  action?: React.ReactNode;
}) {
  return (
    <div
      className="border border-gray-200 bg-white rounded-lg p-4 min-h-[88px] flex flex-col justify-between"
      style={{ boxShadow: '0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)' }}
    >
      <p className="text-[11px] font-semibold tracking-wide text-gray-400 uppercase m-0">{label}</p>
      {muted ? (
        <div>
          <p className="text-2xl font-semibold text-gray-300 m-0">—</p>
          {action}
        </div>
      ) : (
        <div>
          <p className="text-2xl font-semibold text-gray-900 m-0">{value}</p>
          {delta && <p className="text-xs text-green-600 mt-1 mb-0">{delta}</p>}
          {note && !delta && <p className="text-xs text-gray-500 mt-1 mb-0">{note}</p>}
        </div>
      )}
    </div>
  );
}

export function DashboardPanel({ dashboard, ga4, gsc, loading, onConnectGsc }: DashboardPanelProps) {
  const ga4Ready = ga4.connected;
  const gscReady = gsc.connected;
  const anyConnected = ga4Ready || gscReady;
  const bothConnected = ga4Ready && gscReady;

  if (!anyConnected && !dashboard?.is_mock) {
    return (
      <div className="mt-6">
        <p className="text-sm font-medium text-gray-500 mb-1">{__('Dashboard preview', 'llmagnet-llm-txt-generator')}</p>
        <p className="text-sm text-gray-400 mb-4">
          {__('KPIs and charts appear here after at least one source is connected.', 'llmagnet-llm-txt-generator')}
        </p>
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 opacity-60">
          {['AI REFERRALS', 'TOP AI SOURCE', 'GSC CLICKS', 'TOP QUERY'].map((label) => (
            <KpiCard key={label} label={label} value="—" muted />
          ))}
        </div>
      </div>
    );
  }

  const ga4Data = dashboard?.ga4;
  const gscData = dashboard?.gsc;
  const showMockBadge = dashboard?.is_mock;

  return (
    <div className="mt-6 space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <span className="inline-flex items-center rounded-full bg-[#EDE9FE] text-[#5B21B6] text-xs font-medium px-3 py-1">
          {__('Last 28 days', 'llmagnet-llm-txt-generator')}
        </span>
        {showMockBadge && (
          <span className="text-xs font-semibold tracking-wide text-[#7c3aed]">
            {__('Sample metrics', 'llmagnet-llm-txt-generator')}
          </span>
        )}
        {loading && <span className="text-xs text-gray-400">{__('Refreshing…', 'llmagnet-llm-txt-generator')}</span>}
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <KpiCard
          label={__('AI REFERRALS (GA4)', 'llmagnet-llm-txt-generator')}
          value={ga4Ready && ga4Data ? ga4Data.kpis.ai_referrals.value.toLocaleString() : '—'}
          delta={ga4Ready && ga4Data ? ga4Data.kpis.ai_referrals.delta : undefined}
          muted={!ga4Ready}
        />
        <KpiCard
          label={__('TOP AI SOURCE', 'llmagnet-llm-txt-generator')}
          value={ga4Ready && ga4Data ? ga4Data.kpis.top_ai_source.value : '—'}
          note={ga4Ready && ga4Data ? ga4Data.kpis.top_ai_source.note : undefined}
          muted={!ga4Ready}
        />
        <KpiCard
          label={__('GSC CLICKS', 'llmagnet-llm-txt-generator')}
          value={gscReady && gscData ? gscData.kpis.clicks.value.toLocaleString() : '—'}
          delta={gscReady && gscData ? gscData.kpis.clicks.delta : undefined}
          muted={!gscReady}
          action={
            !gscReady ? (
              <button
                type="button"
                className="text-xs text-[#7c3aed] underline mt-1 bg-transparent border-none p-0 cursor-pointer"
                onClick={onConnectGsc}
              >
                {__('Connect Search Console', 'llmagnet-llm-txt-generator')}
              </button>
            ) : undefined
          }
        />
        <KpiCard
          label={bothConnected ? __('AVG POSITION', 'llmagnet-llm-txt-generator') : __('TOP QUERY', 'llmagnet-llm-txt-generator')}
          value={
            gscReady && gscData
              ? bothConnected
                ? gscData.kpis.avg_position.value
                : gscData.queries[0]?.query ?? '—'
              : '—'
          }
          delta={gscReady && gscData && bothConnected ? gscData.kpis.avg_position.delta : undefined}
          muted={!gscReady}
        />
      </div>

      {ga4Ready && ga4Data && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
          <div
            className="lg:col-span-2 border border-gray-200 bg-white rounded-lg p-5"
            style={{ boxShadow: '0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)' }}
          >
            <h3 className="text-base font-semibold text-gray-900 m-0">
              {bothConnected
                ? __('AI / referral traffic', 'llmagnet-llm-txt-generator')
                : __('AI / referral traffic (GA4)', 'llmagnet-llm-txt-generator')}
            </h3>
            <p className="text-sm text-gray-500 mt-1 mb-4">
              {bothConnected
                ? __('Sessions from AI chat & assistant referrers', 'llmagnet-llm-txt-generator')
                : __('Search Console panels stay hidden until connected', 'llmagnet-llm-txt-generator')}
            </p>
            <ConnectionsTrafficChart series={ga4Data.series} showOther={bothConnected} />
            {bothConnected && (
              <div className="flex flex-wrap gap-4 mt-3 text-xs text-gray-500">
                <span className="inline-flex items-center gap-1.5">
                  <span className="inline-block w-3 h-0.5 bg-[#7c3aed] rounded" aria-hidden />
                  {__('AI referrals', 'llmagnet-llm-txt-generator')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <span
                    className="inline-block w-3 h-0.5 bg-[#D588FC] rounded"
                    style={{ backgroundImage: 'repeating-linear-gradient(90deg, #D588FC 0 3px, transparent 3px 5px)' }}
                    aria-hidden
                  />
                  {__('Other referrals', 'llmagnet-llm-txt-generator')}
                </span>
              </div>
            )}
          </div>

          {bothConnected && (
            <div
              className="border border-gray-200 bg-white rounded-lg p-5"
              style={{ boxShadow: '0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)' }}
            >
              <h3 className="text-base font-semibold text-gray-900 m-0">
                {__('Top landing pages', 'llmagnet-llm-txt-generator')}
              </h3>
              <p className="text-sm text-gray-500 mt-1 mb-4">
                {__('From AI / referral sessions', 'llmagnet-llm-txt-generator')}
              </p>
              <table className="w-full text-sm">
                <thead>
                  <tr className="text-left text-gray-400 text-xs uppercase">
                    <th className="pb-2 font-semibold">{__('Page', 'llmagnet-llm-txt-generator')}</th>
                    <th className="pb-2 font-semibold text-right">{__('Sessions', 'llmagnet-llm-txt-generator')}</th>
                  </tr>
                </thead>
                <tbody>
                  {ga4Data.landing_pages.map((row) => (
                    <tr key={row.path} className="border-t border-gray-100">
                      <td className="py-2 text-gray-700 font-mono text-xs">{row.path}</td>
                      <td className="py-2 text-right text-gray-900">{row.sessions}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      )}

      {gscReady && gscData && bothConnected && (
        <div
          className="border border-gray-200 bg-white rounded-lg p-5"
          style={{ boxShadow: '0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)' }}
        >
          <h3 className="text-base font-semibold text-gray-900 m-0">
            {__('Search Console · top queries', 'llmagnet-llm-txt-generator')}
          </h3>
          <p className="text-sm text-gray-500 mt-1 mb-4">
            {__(
              'Clicks & impressions · generative signals when available',
              'llmagnet-llm-txt-generator',
            )}
          </p>
          <GscQueriesTable queries={gscData.queries} />
        </div>
      )}

      {dashboard?.message && !dashboard.is_mock && (
        <p className="text-sm text-gray-600 bg-gray-50 border border-gray-200 rounded-md p-3">{dashboard.message}</p>
      )}
    </div>
  );
}
