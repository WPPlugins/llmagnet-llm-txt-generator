/**
 * "MCP & AI" page composition (mcp-ai-spec §6.2, Phase E Lane E2).
 * Tabbed layout: MCP connection · Tools · Activity log.
 */
import { useCallback, useEffect, useId, useState } from 'react';
import { Loader2, ShieldCheck } from 'lucide-react';
import type { McpAccessMode, McpActivityEntry, McpStatus, McpTokenInfo } from './types';
import { getActivity, getStatus, listTokens, saveSettings } from './api';
import { StatusCard } from './status-card';
import { ConnectGuides } from './connect-guides';
import { TokenManager } from './token-manager';
import { ToolsList } from './tools-list';
import { EcosystemCard } from './ecosystem-card';
import { ActivityLog } from './activity-log';
import { ConfirmDialog } from './modal';
import { trackMcpAccessModeChanged } from './tracking';
import { TabBar } from '@/components/ui/tab-bar';
import { __ } from '../../lib/i18n';

type PageTab = 'connection' | 'tools' | 'activity';

function getPageTabs(): Array<{ id: PageTab; label: string }> {
  return [
    { id: 'connection', label: __('MCP connection', 'llmagnet-llm-txt-generator') },
    { id: 'tools', label: __('Tools', 'llmagnet-llm-txt-generator') },
    { id: 'activity', label: __('Activity log', 'llmagnet-llm-txt-generator') },
  ];
}

export function McpPage() {
  const pageTabs = getPageTabs();
  const [status, setStatus] = useState<McpStatus | null>(null);
  const [tokens, setTokens] = useState<McpTokenInfo[]>([]);
  const [hasLegacyToken, setHasLegacyToken] = useState(false);
  const [activity, setActivity] = useState<McpActivityEntry[]>([]);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [activityLoading, setActivityLoading] = useState(false);
  /** Plaintext secret of a token created this session — memory only, never refetched. */
  const [sessionToken, setSessionToken] = useState<string | null>(null);
  const [confirmPublicContent, setConfirmPublicContent] = useState(false);
  const [activeTab, setActiveTab] = useState<PageTab>('connection');
  const tablistId = useId();

  const refreshTokens = useCallback(async () => {
    const data = await listTokens();
    setTokens(data.tokens);
    setHasLegacyToken(data.has_legacy_token);
  }, []);

  const refreshActivity = useCallback(async () => {
    setActivityLoading(true);
    try {
      const data = await getActivity(50);
      setActivity(data.entries);
    } catch {
      // Non-fatal; the card keeps its previous state.
    } finally {
      setActivityLoading(false);
    }
  }, []);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const [statusData, tokensData, activityData] = await Promise.all([
          getStatus(),
          listTokens(),
          getActivity(50),
        ]);
        if (cancelled) return;
        setStatus(statusData);
        setTokens(tokensData.tokens);
        setHasLegacyToken(tokensData.has_legacy_token);
        setActivity(activityData.entries);
      } catch (e) {
        if (!cancelled) {
          setLoadError(
            e instanceof Error
              ? e.message
              : __('Failed to load MCP status.', 'llmagnet-llm-txt-generator'),
          );
        }
      }
    })();
    return () => {
      cancelled = true;
    };
  }, []);

  const applySettings = useCallback(
    async (partial: { enabled?: boolean; access_mode?: McpAccessMode; oauth_enabled?: boolean }) => {
      setSaving(true);
      setSaveError(null);
      try {
        const updated = await saveSettings(partial);
        setStatus((prev) =>
          prev
            ? {
                ...prev,
                settings: updated,
                oauth: { ...prev.oauth, enabled: updated.oauth_enabled },
              }
            : prev,
        );
      } catch (e) {
        setSaveError(
          e instanceof Error
            ? e.message
            : __('Failed to save settings.', 'llmagnet-llm-txt-generator'),
        );
      } finally {
        setSaving(false);
      }
    },
    [],
  );

  const handleToggleEnabled = useCallback(
    (enabled: boolean) => applySettings({ enabled }),
    [applySettings],
  );

  const handleToggleOAuth = useCallback(
    (oauth_enabled: boolean) => applySettings({ oauth_enabled }),
    [applySettings],
  );

  const handleChangeAccessMode = useCallback(
    async (mode: McpAccessMode) => {
      await applySettings({ access_mode: mode });
      trackMcpAccessModeChanged(mode);
    },
    [applySettings],
  );

  const handleTokensChanged = useCallback(async () => {
    await refreshTokens();
    // Token count lives on the status payload too.
    try {
      setStatus(await getStatus());
    } catch {
      // Keep the stale snapshot on transient failures.
    }
  }, [refreshTokens]);

  if (loadError) {
    return (
      <div className="wrap" style={{ maxWidth: 1200, margin: 'auto', padding: '1.5rem' }}>
        <div className="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
          {loadError}
        </div>
      </div>
    );
  }

  if (!status) {
    return (
      <div className="flex items-center justify-center py-24" aria-busy="true">
        <Loader2 className="h-6 w-6 animate-spin text-gray-400" aria-hidden />
        <span className="sr-only">{__('Loading MCP status…', 'llmagnet-llm-txt-generator')}</span>
      </div>
    );
  }

  return (
    <div
      className="wrap"
      style={{
        maxWidth: 1200,
        margin: 'auto',
        paddingTop: '1.5rem',
        paddingInlineStart: '1.5rem',
        paddingInlineEnd: '1.5rem',
        paddingBottom: '2rem',
      }}
    >
      <h1 className="text-xl font-semibold text-gray-900">
        {__('MCP & AI', 'llmagnet-llm-txt-generator')}
      </h1>
      <p className="mt-1 text-sm text-gray-500">
        {__(
          'Connect AI assistants to this site over the Model Context Protocol — analytics, content, and llms.txt tools from one endpoint.',
          'llmagnet-llm-txt-generator',
        )}
      </p>

      {saveError && (
        <div
          className="mt-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700"
          role="alert"
        >
          {saveError}
        </div>
      )}

      <TabBar
        tabs={pageTabs}
        activeTab={activeTab}
        onTabChange={setActiveTab}
        tablistId={tablistId}
        ariaLabel={__('MCP & AI sections', 'llmagnet-llm-txt-generator')}
      />

      <div
        id={`${tablistId}-panel-${activeTab}`}
        role="tabpanel"
        aria-labelledby={`${tablistId}-tab-${activeTab}`}
        className="bg-white p-6 space-y-6"
        style={{ boxShadow: '0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)' }}
      >
        {activeTab === 'connection' && (
          <>
            <StatusCard
              status={status}
              saving={saving}
              onToggleEnabled={handleToggleEnabled}
              onToggleOAuth={handleToggleOAuth}
              onChangeAccessMode={handleChangeAccessMode}
            />

            <ConnectGuides
              status={status}
              sessionToken={sessionToken}
              onRequestPublicContent={() => setConfirmPublicContent(true)}
              onRequestEnableOAuth={() => void handleToggleOAuth(true)}
            />

            <TokenManager
              tokens={tokens}
              hasLegacyToken={hasLegacyToken}
              onTokensChanged={handleTokensChanged}
              onTokenCreated={setSessionToken}
            />

            {/* Security footnote (§6.2 item 7) */}
            <div className="flex items-start gap-2.5 rounded-md border border-gray-200 bg-gray-50 p-4">
              <ShieldCheck className="h-4 w-4 flex-shrink-0 text-gray-500" aria-hidden />
              <p className="m-0 text-xs leading-relaxed text-gray-600">
                {__(
                  'Authentication is required by default. Token secrets are hashed at rest (SHA-256) and shown exactly once. New tokens are read-only unless you choose otherwise, and write tools always require a read/write token regardless of access mode.',
                  'llmagnet-llm-txt-generator',
                )}{' '}
                <a
                  href="https://llmagnet.com/docs/mcp"
                  target="_blank"
                  rel="noreferrer"
                  className="text-[#9333ea] hover:underline"
                >
                  {__('Read the MCP security docs', 'llmagnet-llm-txt-generator')}
                </a>
                .
              </p>
            </div>
          </>
        )}

        {activeTab === 'tools' && (
          <>
            <ToolsList status={status} />
            <EcosystemCard status={status} />
          </>
        )}

        {activeTab === 'activity' && (
          <ActivityLog entries={activity} loading={activityLoading} onRefresh={refreshActivity} />
        )}
      </div>

      {/* ChatGPT tab CTA confirm (consequence text per §11.4) */}
      <ConfirmDialog
        open={confirmPublicContent}
        title={__('Enable public content access?', 'llmagnet-llm-txt-generator')}
        body={
          <p>
            {__(
              'Anyone will be able to read your published content via MCP — the same data search engines already see. Analytics tools stay private, and write tools still require an authenticated read/write token.',
              'llmagnet-llm-txt-generator',
            )}
          </p>
        }
        confirmLabel={__('Enable public content', 'llmagnet-llm-txt-generator')}
        busy={saving}
        onConfirm={async () => {
          await handleChangeAccessMode('public_content');
          setConfirmPublicContent(false);
        }}
        onCancel={() => setConfirmPublicContent(false)}
      />
    </div>
  );
}
