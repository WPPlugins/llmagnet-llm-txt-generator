/**
 * Status hero card (mcp-ai-spec §6.2.1):
 * enable/disable toggle, access-mode radios (confirm dialog on public_read),
 * endpoint URL copy field, protocol/tool badges, "Test connection" self-test.
 */
import React, { useState } from 'react';
import { CheckCircle2, Loader2, Plug, XCircle } from 'lucide-react';
import { LlmsUiverseSwitch } from '@/components/llms-uiverse-switch';
import type { McpAccessMode, McpSelfTestResult, McpStatus } from './types';
import { runSelfTest } from './api';
import { ConfirmDialog } from './modal';
import { CopyButton } from './copy-button';
import { Button } from '@/components/ui/button';
import {
  trackMcpEndpointCopied,
  trackMcpServerToggled,
  trackMcpTestConnection,
} from './tracking';
import { __, sprintf } from '../../lib/i18n';

function getAccessModes(): Array<{
  value: McpAccessMode;
  label: string;
  consequence: string;
}> {
  return [
    {
      value: 'private',
      label: __('Private (recommended)', 'llmagnet-llm-txt-generator'),
      consequence: __(
        'Requires a token or Application Password for every request.',
        'llmagnet-llm-txt-generator',
      ),
    },
    {
      value: 'public_content',
      label: __('Public content', 'llmagnet-llm-txt-generator'),
      consequence: __(
        'Anyone can read your published content via MCP (search, markdown, site info). Enables no-auth clients like ChatGPT connectors.',
        'llmagnet-llm-txt-generator',
      ),
    },
    {
      value: 'public_read',
      label: __('Public read', 'llmagnet-llm-txt-generator'),
      consequence: __(
        'Anyone on the internet will be able to read this site\u2019s AI analytics (scores, bot traffic, recommendations).',
        'llmagnet-llm-txt-generator',
      ),
    },
  ];
}

export function StatusCard({
  status,
  saving,
  onToggleEnabled,
  onToggleOAuth,
  onChangeAccessMode,
}: {
  status: McpStatus;
  saving: boolean;
  onToggleEnabled: (enabled: boolean) => Promise<void>;
  onToggleOAuth: (enabled: boolean) => Promise<void>;
  onChangeAccessMode: (mode: McpAccessMode) => Promise<void>;
}) {
  const { settings } = status;
  const accessModes = getAccessModes();
  const [confirmPublicRead, setConfirmPublicRead] = useState(false);
  const [pendingMode, setPendingMode] = useState<McpAccessMode | null>(null);
  const [testing, setTesting] = useState(false);
  const [testResult, setTestResult] = useState<McpSelfTestResult | null>(null);
  const [testError, setTestError] = useState<string | null>(null);

  const handleToggle = async (next: boolean) => {
    trackMcpServerToggled(next);
    await onToggleEnabled(next);
  };

  const activeMode = pendingMode ?? settings.access_mode;

  const handleModeSelect = (mode: McpAccessMode) => {
    if (saving || mode === activeMode) return;
    if (mode === 'public_read') {
      setConfirmPublicRead(true);
      return;
    }
    setPendingMode(mode);
    void onChangeAccessMode(mode)
      .then(() => setPendingMode(null))
      .catch(() => setPendingMode(null));
  };

  const handleTest = async () => {
    setTesting(true);
    setTestError(null);
    setTestResult(null);
    try {
      const result = await runSelfTest();
      setTestResult(result);
      trackMcpTestConnection(result.ok ? 'pass' : 'fail');
    } catch (e) {
      setTestError(
        e instanceof Error
          ? e.message
          : __('Self-test request failed.', 'llmagnet-llm-txt-generator'),
      );
      trackMcpTestConnection('error');
    } finally {
      setTesting(false);
    }
  };

  const protocolLatest = status.protocol_versions[status.protocol_versions.length - 1] || '';

  return (
    <section>
      {/* On/off state + toggle */}
      <div className="flex items-center justify-between gap-4 flex-wrap">
        <div className="flex items-center gap-3 min-w-0">
          <span
            className={`flex h-10 w-10 items-center justify-center rounded-full ${
              settings.enabled ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-400'
            }`}
            aria-hidden
          >
            <Plug className="h-5 w-5" />
          </span>
          <div className="min-w-0">
            <h2 className="text-lg font-semibold text-gray-900">
              {settings.enabled
                ? __('MCP server is active', 'llmagnet-llm-txt-generator')
                : __('MCP server is disabled', 'llmagnet-llm-txt-generator')}
            </h2>
            <p className="text-sm text-gray-500">
              {settings.enabled
                ? __(
                    'AI assistants can connect to this site over the Model Context Protocol.',
                    'llmagnet-llm-txt-generator',
                  )
                : __(
                    'All MCP requests are rejected while the server is disabled.',
                    'llmagnet-llm-txt-generator',
                  )}
            </p>
          </div>
        </div>
        <LlmsUiverseSwitch
          checked={settings.enabled}
          disabled={saving}
          onChange={(checked) => void handleToggle(checked)}
          aria-label={__('Enable MCP server', 'llmagnet-llm-txt-generator')}
        />
      </div>

      {/* Badges */}
      <div className="mt-4 flex flex-wrap gap-2">
        <Badge>{sprintf(__('Protocol %s', 'llmagnet-llm-txt-generator'), protocolLatest)}</Badge>
        <Badge>
          {sprintf(
            __('%1$d tools (%2$d read / %3$d write)', 'llmagnet-llm-txt-generator'),
            status.tool_counts.total,
            status.tool_counts.read,
            status.tool_counts.write,
          )}
        </Badge>
        <Badge>
          {status.has_legacy_token
            ? __('Auth: tokens + legacy, Application Passwords', 'llmagnet-llm-txt-generator')
            : __('Auth: tokens, Application Passwords', 'llmagnet-llm-txt-generator')}
        </Badge>
        {!status.pretty_permalinks && (
          <Badge tone="warning">
            {__(
              'Plain permalinks — clients must use the ?rest_route= URL shown below',
              'llmagnet-llm-txt-generator',
            )}
          </Badge>
        )}
      </div>

      {/* Endpoint copy field */}
      <div className="mt-5">
        <label
          htmlFor="llmagnet-mcp-endpoint"
          className="block text-sm font-medium text-gray-700"
        >
          {__('MCP endpoint URL', 'llmagnet-llm-txt-generator')}
        </label>
        <div className="mt-1 flex items-center gap-2">
          <input
            id="llmagnet-mcp-endpoint"
            type="text"
            readOnly
            value={status.endpoint}
            dir="ltr"
            onFocus={(e) => e.currentTarget.select()}
            className="flex-1 min-w-0 rounded-md border border-gray-300 bg-gray-50 px-3 py-2 text-sm font-mono text-gray-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#9333ea]"
          />
          <CopyButton text={status.endpoint} onCopied={trackMcpEndpointCopied} />
        </div>
      </div>

      {/* Access mode */}
      <fieldset className="mt-5">
        <legend className="text-sm font-medium text-gray-700">
          {__('Access mode', 'llmagnet-llm-txt-generator')}
        </legend>
        <p className="mt-0.5 text-xs text-gray-500">
          {__(
            'Write tools always require an authenticated read/write token — no mode changes that.',
            'llmagnet-llm-txt-generator',
          )}
        </p>
        <div className="mt-2 space-y-2">
          {accessModes.map((mode) => (
            <label
              key={mode.value}
              htmlFor={`llmagnet-mcp-access-mode-${mode.value}`}
              className={`grid cursor-pointer grid-cols-[1rem_1fr] items-start gap-x-3 gap-y-1 rounded-md border p-3 transition-colors ${
                activeMode === mode.value
                  ? 'border-[#9333ea] bg-purple-50/40'
                  : 'border-gray-200 hover:bg-gray-50'
              } ${saving ? 'opacity-60' : ''}`}
            >
              <input
                id={`llmagnet-mcp-access-mode-${mode.value}`}
                type="radio"
                name="llmagnet-mcp-access-mode"
                value={mode.value}
                checked={activeMode === mode.value}
                disabled={saving}
                onChange={() => handleModeSelect(mode.value)}
                className="col-start-1 row-start-1 h-4 w-4 self-start cursor-pointer"
              />
              <span className="col-start-2 row-start-1 min-w-0 text-sm font-medium leading-4 text-gray-900">
                {mode.label}
              </span>
              <span
                className={`col-start-2 row-start-2 min-w-0 block text-xs leading-snug ${
                  mode.value === 'public_read' ? 'text-amber-700' : 'text-gray-500'
                }`}
              >
                {mode.consequence}
              </span>
            </label>
          ))}
        </div>
      </fieldset>

      {/* OAuth — private ChatGPT / strict-client connections */}
      <div className="mt-5 border-t border-gray-100 pt-4">
        <div className="flex items-center justify-between gap-4 flex-wrap">
          <div className="min-w-0">
            <h3 className="text-sm font-medium text-gray-900">
              {__('OAuth sign-in (ChatGPT)', 'llmagnet-llm-txt-generator')}
            </h3>
            <p className="mt-0.5 text-xs text-gray-500">
              {__(
                'Lets ChatGPT and other strict clients connect privately — no public access mode needed. Users approve each connection on a consent screen.',
                'llmagnet-llm-txt-generator',
              )}
            </p>
          </div>
          <LlmsUiverseSwitch
            checked={settings.oauth_enabled}
            disabled={saving || !settings.enabled}
            onChange={(checked) => void onToggleOAuth(checked)}
            aria-label={__('Enable OAuth sign-in', 'llmagnet-llm-txt-generator')}
          />
        </div>
        {!settings.enabled && (
          <p className="mt-2 text-xs text-gray-500">
            {__('Enable the MCP server first.', 'llmagnet-llm-txt-generator')}
          </p>
        )}
        {settings.oauth_enabled && status.oauth.connections_count > 0 && (
          <p className="mt-2 text-xs text-gray-500">
            {sprintf(
              __('%d active OAuth connection(s).', 'llmagnet-llm-txt-generator'),
              status.oauth.connections_count,
            )}
          </p>
        )}
      </div>

      {/* Test connection */}
      <div className="mt-5 border-t border-gray-100 pt-4">
        <div className="flex items-center gap-3 flex-wrap">
          <Button type="button" variant="default" size="sm" onClick={handleTest} disabled={testing || !settings.enabled}>
            {testing && <Loader2 className="h-4 w-4 animate-spin" aria-hidden />}
            {__('Test connection', 'llmagnet-llm-txt-generator')}
          </Button>
          {!settings.enabled && (
            <span className="text-xs text-gray-500">
              {__('Enable the server to run the self-test.', 'llmagnet-llm-txt-generator')}
            </span>
          )}
        </div>
        {testError && (
          <p className="mt-2 text-sm text-red-600" role="alert">
            {testError}
          </p>
        )}
        {testResult && (
          <ul
            className="mt-3 space-y-1.5"
            aria-label={__('Self-test results', 'llmagnet-llm-txt-generator')}
          >
            {testResult.steps.map((step) => (
              <li key={step.id} className="flex items-start gap-2 text-sm">
                {step.ok ? (
                  <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-green-600" aria-hidden />
                ) : (
                  <XCircle className="mt-0.5 h-4 w-4 flex-shrink-0 text-red-600" aria-hidden />
                )}
                <span className="min-w-0">
                  <span className="font-medium text-gray-900">{step.label}</span>{' '}
                  <span className={step.ok ? 'text-gray-500' : 'text-red-600'}>
                    — {step.message}
                  </span>
                </span>
              </li>
            ))}
          </ul>
        )}
      </div>

      <ConfirmDialog
        open={confirmPublicRead}
        title={__('Enable public read access?', 'llmagnet-llm-txt-generator')}
        body={
          <>
            <p>
              {__(
                "Anyone on the internet will be able to read this site's AI analytics — visibility scores, bot traffic, and recommendations — without authentication.",
                'llmagnet-llm-txt-generator',
              )}
            </p>
            <p className="mt-2">
              {__(
                'Published content also becomes readable anonymously. Write tools still require an authenticated read/write token.',
                'llmagnet-llm-txt-generator',
              )}
            </p>
          </>
        }
        confirmLabel={__('Enable public read', 'llmagnet-llm-txt-generator')}
        destructive
        busy={saving}
        onConfirm={async () => {
          setPendingMode('public_read');
          try {
            await onChangeAccessMode('public_read');
          } finally {
            setPendingMode(null);
            setConfirmPublicRead(false);
          }
        }}
        onCancel={() => setConfirmPublicRead(false)}
      />
    </section>
  );
}

function Badge({
  children,
  tone = 'default',
}: {
  children: React.ReactNode;
  tone?: 'default' | 'warning';
}) {
  return (
    <span
      className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ${
        tone === 'warning' ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-700'
      }`}
    >
      {children}
    </span>
  );
}
