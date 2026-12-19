import { useCallback, useEffect, useMemo, useState } from 'react';
import { useBootstrap } from '@/hooks/use-bootstrap';
import { ConnectionCards } from './connection-cards';
import { DashboardPanel } from './dashboard-panel';
import { PropertyPickerModal } from './property-picker-modal';
import {
  disconnect,
  getDashboard,
  getStatus,
  startOAuth,
  syncDashboard,
} from './api';
import {
  trackConnectionsConnectClicked,
  trackConnectionsDisconnected,
  trackConnectionsRefresh,
} from './tracking';
import type {
  ConnectionSource,
  ConnectionsStatus,
  DashboardPayload,
  PreviewState,
  SourceStatus,
} from './types';
import { __ } from '../../lib/i18n';

const EMPTY_SOURCE: SourceStatus = {
  connected: false,
  pending_pick: false,
  property_id: '',
  property_name: '',
  last_sync: null,
  connected_at: null,
};

function applyPreview(
  status: ConnectionsStatus,
  preview: PreviewState | null | undefined,
): ConnectionsStatus {
  if (!preview) return status;
  if (preview === 'empty') {
    return {
      ...status,
      ga4: { ...EMPTY_SOURCE },
      gsc: { ...EMPTY_SOURCE },
    };
  }
  if (preview === 'partial') {
    return {
      ...status,
      ga4: {
        connected: true,
        pending_pick: false,
        property_id: 'properties/000000000',
        property_name: 'example.com',
        last_sync: new Date(Date.now() - 2 * 3_600_000).toISOString(),
        connected_at: new Date().toISOString(),
      },
      gsc: { ...EMPTY_SOURCE },
    };
  }
  return {
    ...status,
    ga4: {
      connected: true,
      pending_pick: false,
      property_id: 'properties/000000000',
      property_name: 'example.com',
      last_sync: new Date().toISOString(),
      connected_at: new Date().toISOString(),
    },
    gsc: {
      connected: true,
      pending_pick: false,
      property_id: 'sc-domain:example.com',
      property_name: 'sc-domain:example.com',
      last_sync: new Date().toISOString(),
      connected_at: new Date().toISOString(),
    },
  };
}

export function ConnectionsPage() {
  const { data } = useBootstrap('llmagnetConnectionsData');
  const [status, setStatus] = useState<ConnectionsStatus | null>(null);
  const [dashboard, setDashboard] = useState<DashboardPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [dashLoading, setDashLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [connecting, setConnecting] = useState<ConnectionSource | null>(null);
  const [pickerSource, setPickerSource] = useState<ConnectionSource | null>(null);
  const [notice, setNotice] = useState<{ type: string; message: string } | null>(
    data?.pickSource ? null : (data?.adminNotice ?? null),
  );

  const previewState = data?.connections?.previewState ?? null;
  const mockEnabled = data?.connections?.mockDashboardEnabled ?? false;

  const previewDashboard = useCallback(
    (dash: DashboardPayload, effective: ConnectionsStatus): DashboardPayload => {
      if (!previewState || previewState === 'empty') return dash;
      const ga4On = effective.ga4.connected;
      const gscOn = effective.gsc.connected;
      if (!ga4On && !gscOn) return dash;
      return {
        is_mock: true,
        range_days: 28,
        ga4_active: ga4On,
        gsc_active: gscOn,
        ga4: ga4On
          ? {
              kpis: {
                ai_referrals: { value: 1284, delta: '+18% vs prior' },
                top_ai_source: { value: 'ChatGPT', note: '42% of AI sessions' },
              },
              series: [
                { date: '2026-08-14', ai: 32, other: 18 },
                { date: '2026-08-21', ai: 38, other: 20 },
                { date: '2026-08-28', ai: 44, other: 19 },
                { date: '2026-09-04', ai: 52, other: 22 },
              ],
              landing_pages: [
                { path: '/welcome', sessions: 312 },
                { path: '/blog/ai-visibility', sessions: 198 },
                { path: '/docs/llms-txt', sessions: 141 },
                { path: '/products/widget', sessions: 96 },
              ],
            }
          : undefined,
        gsc: gscOn
          ? {
              kpis: {
                clicks: { value: 6902, delta: '+9%' },
                avg_position: { value: 14.2, delta: '+1.1' },
              },
              queries: [
                { query: 'llms.txt wordpress', clicks: 420, impressions: 6100, position: 8.4, note: 'AI overview' },
                { query: 'ai bot analytics', clicks: 188, impressions: 2400, position: 12.1, note: '' },
                { query: 'woocommerce ucp', clicks: 96, impressions: 1100, position: 19.0, note: 'AI overview' },
                { query: 'schema json-ld seo', clicks: 71, impressions: 980, position: 15.3, note: '' },
              ],
            }
          : undefined,
      };
    },
    [previewState],
  );

  const loadDashboard = useCallback(
    async (effective: ConnectionsStatus) => {
      setDashLoading(true);
      try {
        const dashData = await getDashboard();
        setDashboard(previewDashboard(dashData, effective));
      } catch (e) {
        setError((prev) =>
          prev ??
          (e instanceof Error
            ? e.message
            : __('Could not load the dashboard preview', 'llmagnet-llm-txt-generator')),
        );
      } finally {
        setDashLoading(false);
      }
    },
    [previewDashboard],
  );

  const refreshStatus = useCallback(async () => {
    setError(null);
    const statusData = await getStatus();
    const effective = applyPreview(statusData, previewState);
    setStatus(effective);
    return effective;
  }, [previewState]);

  const refresh = useCallback(async () => {
    const effective = await refreshStatus();
    void loadDashboard(effective);
  }, [refreshStatus, loadDashboard]);

  useEffect(() => {
    let cancelled = false;
    const maxWait = window.setTimeout(() => {
      if (!cancelled) {
        setLoading(false);
        setError((prev) =>
          prev ??
          __('Connections is taking too long to load. Try refreshing the page.', 'llmagnet-llm-txt-generator'),
        );
      }
    }, 12000);

    (async () => {
      setLoading(true);
      setError(null);
      try {
        const effective = await refreshStatus();
        if (cancelled) return;
        setLoading(false);
        void loadDashboard(effective);
      } catch (e) {
        if (!cancelled) {
          setError(
            e instanceof Error ? e.message : __('Could not load connections', 'llmagnet-llm-txt-generator'),
          );
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
        window.clearTimeout(maxWait);
      }
    })();

    return () => {
      cancelled = true;
      window.clearTimeout(maxWait);
    };
  }, [refreshStatus, loadDashboard]);

  useEffect(() => {
    const pick = data?.pickSource;
    if (pick === 'ga4' || pick === 'gsc') {
      setPickerSource(pick);
      setNotice(null);
    }
  }, [data?.pickSource]);

  const effectiveStatus = useMemo(() => {
    if (!status) return null;
    return applyPreview(status, previewState);
  }, [status, previewState]);

  const handleConnect = async (source: ConnectionSource) => {
    trackConnectionsConnectClicked(source);
    setConnecting(source);
    setError(null);
    try {
      const { start_url: startUrl } = await startOAuth(source);
      window.location.href = startUrl;
    } catch (e) {
      setError(e instanceof Error ? e.message : __('OAuth could not start', 'llmagnet-llm-txt-generator'));
      setConnecting(null);
    }
  };

  const handleDisconnect = async (source: ConnectionSource) => {
    if (previewState) return;
    try {
      await disconnect(source);
      trackConnectionsDisconnected(source);
      await refresh();
    } catch (e) {
      setError(e instanceof Error ? e.message : __('Disconnect failed', 'llmagnet-llm-txt-generator'));
    }
  };

  const applyDashboard = async (effective: ConnectionsStatus) => {
    setDashLoading(true);
    trackConnectionsRefresh();
    try {
      const useLiveSync = !mockEnabled && !previewState && (effective.live_sync_enabled ?? false);
      const dashData = useLiveSync ? await syncDashboard() : await getDashboard();
      setDashboard(previewDashboard(dashData, effective));
      if (useLiveSync) {
        const statusData = await getStatus();
        setStatus(applyPreview(statusData, previewState));
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : __('Refresh failed', 'llmagnet-llm-txt-generator'));
    } finally {
      setDashLoading(false);
    }
  };

  const handleRefreshDashboard = async () => {
    const effective = effectiveStatus ?? (await refreshStatus());
    await applyDashboard(effective);
  };

  const handlePropertySaved = async () => {
    setNotice(null);
    const effective = await refreshStatus();
    await applyDashboard(effective);
  };

  if (!data) {
    return (
      <p className="text-red-600">{__('Connections bootstrap data missing.', 'llmagnet-llm-txt-generator')}</p>
    );
  }

  const ga4 = effectiveStatus?.ga4 ?? EMPTY_SOURCE;
  const gsc = effectiveStatus?.gsc ?? EMPTY_SOURCE;
  const partialBanner = ga4.connected && !gsc.connected;

  return (
    <div className="max-w-5xl">
      {(mockEnabled || previewState) && (
        <p className="inline-flex text-xs font-medium bg-[#EDE9FE] text-[#5B21B6] border border-[#DDD6FE] rounded-full px-3 py-1 mb-4">
          {__('Design preview · sample metrics', 'llmagnet-llm-txt-generator')}
        </p>
      )}

      <header className="mb-6">
        <h1 className="text-2xl font-bold text-[#1B0C27] m-0">
          {__('GA4 & Search Console', 'llmagnet-llm-txt-generator')}
        </h1>
        <p className="text-sm text-gray-500 mt-2 mb-0 max-w-2xl">
          {__(
            'Connect Google Analytics 4 and Search Console to see AI referral traffic and generative search insights.',
            'llmagnet-llm-txt-generator',
          )}
        </p>
      </header>

      {notice && (
        <div
          className={`mb-4 rounded-md border px-4 py-3 text-sm ${
            notice.type === 'success'
              ? 'bg-green-50 border-green-200 text-green-800'
              : 'bg-red-50 border-red-200 text-red-800'
          }`}
        >
          {notice.message}
          <button
            type="button"
            className="ml-3 underline bg-transparent border-none cursor-pointer text-inherit"
            onClick={() => setNotice(null)}
          >
            {__('Dismiss', 'llmagnet-llm-txt-generator')}
          </button>
        </div>
      )}

      {partialBanner && (
        <div className="mb-4 rounded-md border border-[#DDD6FE] bg-[#F5F3FF] px-4 py-3 text-sm text-[#5B21B6]">
          {__(
            'GA4 is connected. Add Search Console to unlock query & generative search insights — dashboard shows GA4 only for now.',
            'llmagnet-llm-txt-generator',
          )}
        </div>
      )}

      {effectiveStatus?.sync_error && !mockEnabled && !previewState && (
        <div className="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
          {effectiveStatus.sync_error}
        </div>
      )}

      {error && (
        <div className="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{error}</div>
      )}

      {loading && !effectiveStatus ? (
        <p className="text-sm text-gray-500">{__('Loading…', 'llmagnet-llm-txt-generator')}</p>
      ) : effectiveStatus ? (
        <>
          <ConnectionCards
            ga4={ga4}
            gsc={gsc}
            oauthConfigured={effectiveStatus.oauth_configured}
            oauthMode={effectiveStatus.oauth_mode ?? 'broker'}
            oauthBlocker={effectiveStatus.oauth_blocker}
            connecting={connecting}
            onConnect={(source) => void handleConnect(source)}
            onDisconnect={(source) => void handleDisconnect(source)}
            onChangeProperty={setPickerSource}
            onRefresh={() => void handleRefreshDashboard()}
          />

          <DashboardPanel
            dashboard={dashboard}
            ga4={ga4}
            gsc={gsc}
            loading={dashLoading}
            onConnectGsc={() => void handleConnect('gsc')}
          />
        </>
      ) : (
        <div className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
          <p className="m-0">
            {error ??
              __('Connections could not be loaded. Check that WordPress REST is available.', 'llmagnet-llm-txt-generator')}
          </p>
          <button
            type="button"
            className="mt-3 underline bg-transparent border-none p-0 cursor-pointer text-inherit"
            onClick={() => void refresh().catch(() => undefined)}
          >
            {__('Try again', 'llmagnet-llm-txt-generator')}
          </button>
        </div>
      )}

      {pickerSource && (
        <PropertyPickerModal
          source={pickerSource}
          open={!!pickerSource}
          onClose={() => setPickerSource(null)}
          onSaved={() => void handlePropertySaved()}
        />
      )}
    </div>
  );
}
