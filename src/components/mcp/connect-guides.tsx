/**
 * "Connect your AI client" card (mcp-ai-spec §6.2.2 / §11).
 *
 * Tabbed copy-paste configs pre-filled with the live endpoint URL. Token
 * placeholder `<YOUR_TOKEN>`; when a token was created in this session its
 * secret is still in memory (never refetched), so each snippet offers
 * "Copy with token" too.
 */
import React, { useId, useState } from 'react';
import type { McpAccessMode, McpStatus } from './types';
import { McpCard } from './card';
import { CopyButton } from './copy-button';
import {
  trackMcpClientTabSelected,
  trackMcpPromptCopied,
  trackMcpSnippetCopied,
} from './tracking';
import { Sparkles } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { TabBar } from '@/components/ui/tab-bar';
import { __, sprintf } from '../../lib/i18n';

const TOKEN_PLACEHOLDER = '<YOUR_TOKEN>';

type ClientId =
  | 'claude'
  | 'claude-code'
  | 'cursor'
  | 'chatgpt'
  | 'vscode'
  | 'openclaw'
  | 'nanoclaw'
  | 'hermes'
  | 'other';

const TABS: Array<{ id: ClientId; label: string }> = [
  { id: 'claude', label: 'Claude' },
  { id: 'claude-code', label: 'Claude Code' },
  { id: 'cursor', label: 'Cursor' },
  { id: 'chatgpt', label: 'ChatGPT' },
  { id: 'vscode', label: 'VS Code' },
  { id: 'openclaw', label: 'OpenClaw' },
  { id: 'nanoclaw', label: 'NanoClaw' },
  { id: 'hermes', label: 'Hermes' },
  { id: 'other', label: __('Other', 'llmagnet-llm-txt-generator') },
];

const SERVER_NAME = 'my-site-llmagnet';
const GROUP_ID_PLACEHOLDER = '<AGENT_GROUP_ID>';

function buildSnippet(client: ClientId, endpoint: string): string {
  switch (client) {
    case 'claude':
      return JSON.stringify(
        {
          mcpServers: {
            'my-site-llmagnet': {
              command: 'npx',
              args: [
                '-y',
                'mcp-remote',
                endpoint,
                '--header',
                `Authorization: Bearer ${TOKEN_PLACEHOLDER}`,
              ],
            },
          },
        },
        null,
        2,
      );
    case 'claude-code':
      return [
        'claude mcp add --transport http my-site-llmagnet \\',
        `  ${endpoint} \\`,
        `  --header "Authorization: Bearer ${TOKEN_PLACEHOLDER}"`,
      ].join('\n');
    case 'cursor':
      return JSON.stringify(
        {
          mcpServers: {
            'my-site-llmagnet': {
              url: endpoint,
              headers: { Authorization: `Bearer ${TOKEN_PLACEHOLDER}` },
            },
          },
        },
        null,
        2,
      );
    case 'vscode':
      return JSON.stringify(
        {
          servers: {
            'my-site-llmagnet': {
              type: 'http',
              url: endpoint,
              headers: { Authorization: `Bearer ${TOKEN_PLACEHOLDER}` },
            },
          },
        },
        null,
        2,
      );
    case 'openclaw':
      return JSON.stringify(
        {
          mcp: {
            servers: {
              [SERVER_NAME]: {
                url: endpoint,
                transport: 'streamable-http',
                headers: { Authorization: `Bearer ${TOKEN_PLACEHOLDER}` },
              },
            },
          },
        },
        null,
        2,
      );
    case 'nanoclaw':
      return [
        'ncl groups config add-mcp-server \\',
        `  --id ${GROUP_ID_PLACEHOLDER} \\`,
        `  --name ${SERVER_NAME} \\`,
        '  --command npx \\',
        `  --args '["-y","mcp-remote","${endpoint}","--header","Authorization: Bearer ${TOKEN_PLACEHOLDER}"]'`,
      ].join('\n');
    case 'hermes':
      return [
        'mcp_servers:',
        `  ${SERVER_NAME}:`,
        `    url: "${endpoint}"`,
        '    headers:',
        `      Authorization: "Bearer ${TOKEN_PLACEHOLDER}"`,
      ].join('\n');
    case 'other':
      return [
        `curl -s ${endpoint} \\`,
        `  -H "Authorization: Bearer ${TOKEN_PLACEHOLDER}" -H "Content-Type: application/json" \\`,
        `  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'`,
      ].join('\n');
    case 'chatgpt':
      return '';
  }
}

/**
 * Natural-language setup prompt for agentic clients (Cursor, Claude Code, VS
 * Code Copilot, OpenClaw, NanoClaw, Hermes). Pasting it lets the AI agent
 * install the MCP server itself — write the config file (or run the CLI),
 * then verify the connection. Returns null for clients without an agent that
 * can edit config / run commands (Claude Desktop, ChatGPT, generic).
 */
function buildPrompt(client: ClientId, endpoint: string): string | null {
  const config = buildSnippet(client, endpoint);
  const intro =
    "I want to connect you to my WordPress site's MCP server so you can use its " +
    'tools (read-only access to my site content and SEO/analytics data). Please set ' +
    'this up for me end to end.';
  const tokenNote =
    `If ${TOKEN_PLACEHOLDER} is still a placeholder below, ask me for my access token ` +
    'and substitute it; otherwise the real token is already filled in.';

  switch (client) {
    case 'cursor':
      return [
        intro,
        '',
        'Steps:',
        '1. Open the file `~/.cursor/mcp.json` (or `.cursor/mcp.json` in this project ' +
          'root for a project-scoped server). Create it if it does not exist.',
        '2. Merge the server below into the `mcpServers` object — do not overwrite any ' +
          'servers I already have configured:',
        '',
        config,
        '',
        `The server is named "my-site-llmagnet", speaks Streamable HTTP at ${endpoint}, ` +
          'and authenticates with the Bearer token in the config above.',
        tokenNote,
        '3. After saving, tell me to reload Cursor so the server appears under ' +
          'Settings → MCP, then list the tools it exposes to confirm it works. Do not ' +
          'change anything else in my config.',
      ].join('\n');
    case 'claude-code':
      return [
        intro,
        '',
        'Run this command in the terminal to register the server:',
        '',
        config,
        '',
        tokenNote,
        'Then run `claude mcp list` to confirm "my-site-llmagnet" is connected, and ' +
          'list the tools it exposes. The server is read-only and safe to add.',
      ].join('\n');
    case 'vscode':
      return [
        intro,
        '',
        'Steps:',
        '1. Open or create `.vscode/mcp.json` in this workspace (used by GitHub Copilot ' +
          'agent mode). Merge the server below into the `servers` object without removing ' +
          'any existing entries:',
        '',
        config,
        '',
        `The server "my-site-llmagnet" speaks Streamable HTTP at ${endpoint} with the ` +
          'Bearer token shown above.',
        tokenNote,
        '2. After saving, tell me to start the server from the mcp.json gutter / Command ' +
          'Palette, then list its tools to confirm the connection. Do not change anything else.',
      ].join('\n');
    case 'openclaw':
      return [
        intro,
        '',
        'Steps:',
        '1. Open or create `~/.openclaw/openclaw.json`. Merge the server below into ' +
          '`mcp.servers` without removing any existing servers or other OpenClaw settings:',
        '',
        config,
        '',
        `The server "${SERVER_NAME}" speaks Streamable HTTP at ${endpoint} with the ` +
          'Bearer token in the headers above. Do not wrap it with mcp-remote — OpenClaw ' +
          'supports remote HTTP MCP natively.',
        tokenNote,
        `2. After saving, run \`openclaw mcp doctor ${SERVER_NAME} --probe\` and list ` +
          'the tools it exposes to confirm it works. Do not change anything else.',
      ].join('\n');
    case 'nanoclaw':
      return [
        intro,
        '',
        'Steps:',
        '1. Run `ncl groups list` and use that agent group ID in the command below.',
        '2. Register the server (NanoClaw talks to remote HTTP MCP through the mcp-remote shim):',
        '',
        config,
        '',
        tokenNote,
        `3. Run \`ncl groups restart --id ${GROUP_ID_PLACEHOLDER}\` with the same group ID, ` +
          `then confirm "${SERVER_NAME}" is connected and list the tools it exposes. ` +
          'The server is read-only and safe to add.',
      ].join('\n');
    case 'hermes':
      return [
        intro,
        '',
        'Steps:',
        '1. Open or create `~/.hermes/config.yaml`. Merge the server below into ' +
          '`mcp_servers` without removing any existing servers:',
        '',
        config,
        '',
        `The server "${SERVER_NAME}" speaks Streamable HTTP at ${endpoint} with the ` +
          'Bearer token in the headers above. Hermes supports remote HTTP MCP natively.',
        tokenNote,
        '2. After saving, start Hermes with `hermes chat` (or type `/reload-mcp` if it is ' +
          'already running), then list the tools it exposes to confirm it works. ' +
          'Do not change anything else.',
      ].join('\n');
    case 'claude':
    case 'chatgpt':
    case 'other':
      return null;
  }
}

function Steps({ items }: { items: React.ReactNode[] }) {
  return (
    <ol className="list-decimal space-y-1 ps-5 text-sm text-gray-700">
      {items.map((item, i) => (
        <li key={i}>{item}</li>
      ))}
    </ol>
  );
}

function Snippet({
  client,
  snippet,
  sessionToken,
  prompt,
  clientLabel,
}: {
  client: ClientId;
  snippet: string;
  sessionToken: string | null;
  /** Natural-language setup prompt for agentic clients; null hides the prompt UI. */
  prompt?: string | null;
  /** Display name of the client, used in the prompt helper text. */
  clientLabel?: string;
}) {
  return (
    <div className="mt-3">
      <pre
        dir="ltr"
        className="overflow-x-auto rounded-md bg-gray-900 p-4 text-xs leading-relaxed text-gray-100"
      >
        <code>{snippet}</code>
      </pre>
      <div className="mt-2 flex flex-wrap items-center gap-2">
        <CopyButton
          text={snippet}
          label={__('Copy config', 'llmagnet-llm-txt-generator')}
          onCopied={() => trackMcpSnippetCopied(client, false)}
        />
        {sessionToken && (
          <CopyButton
            text={snippet.split(TOKEN_PLACEHOLDER).join(sessionToken)}
            label={__('Copy with token', 'llmagnet-llm-txt-generator')}
            onCopied={() => trackMcpSnippetCopied(client, true)}
          />
        )}
        {!sessionToken && (
          <span className="text-xs text-gray-500">
            {sprintf(
              __(
                'Replace %1$s with a token from the Access tokens card below.',
                'llmagnet-llm-txt-generator',
              ),
              TOKEN_PLACEHOLDER,
            )}
          </span>
        )}
      </div>

      {prompt && (
        <div className="mt-3 rounded-md border border-[#9333ea]/30 bg-[#9333ea]/5 p-3">
          <div className="flex items-center gap-1.5 text-sm font-medium text-gray-900">
            <Sparkles className="h-4 w-4 text-[#9333ea]" aria-hidden />
            {__('Let your AI set it up for you', 'llmagnet-llm-txt-generator')}
          </div>
          <p className="mt-1 text-xs leading-relaxed text-gray-600">
            {sprintf(
              __(
                'Copy this prompt and paste it into %1$s. The agent will create the config, connect to this site, and verify the tools — no manual editing needed.',
                'llmagnet-llm-txt-generator',
              ),
              clientLabel ?? __('your AI client', 'llmagnet-llm-txt-generator'),
            )}
          </p>
          <div className="mt-2 flex flex-wrap items-center gap-2">
            <CopyButton
              text={prompt}
              label={__('Copy setup prompt', 'llmagnet-llm-txt-generator')}
              onCopied={() => trackMcpPromptCopied(client, false)}
            />
            {sessionToken && (
              <CopyButton
                text={prompt.split(TOKEN_PLACEHOLDER).join(sessionToken)}
                label={__('Copy prompt with token', 'llmagnet-llm-txt-generator')}
                onCopied={() => trackMcpPromptCopied(client, true)}
              />
            )}
          </div>
        </div>
      )}
    </div>
  );
}

export function ConnectGuides({
  status,
  sessionToken,
  onRequestPublicContent,
  onRequestEnableOAuth,
}: {
  status: McpStatus;
  /** Secret of a token created in this browser session — kept in memory only. */
  sessionToken: string | null;
  /** ChatGPT tab CTA: switch access mode to public_content (with confirm upstream). */
  onRequestPublicContent: () => void;
  /** ChatGPT tab CTA: turn on the on-plugin OAuth server. */
  onRequestEnableOAuth: () => void;
}) {
  const [active, setActive] = useState<ClientId>('claude');
  const tablistId = useId();
  const endpoint = status.endpoint;
  const accessMode: McpAccessMode = status.settings.access_mode;
  const snippet = buildSnippet(active, endpoint);
  const prompt = buildPrompt(active, endpoint);
  const activeLabel = TABS.find((t) => t.id === active)?.label;

  const selectTab = (id: ClientId) => {
    setActive(id);
    trackMcpClientTabSelected(id);
  };

  return (
    <McpCard
      title={__('Connect your AI client', 'llmagnet-llm-txt-generator')}
      description={__(
        "Copy-paste configs pre-filled with this site's MCP endpoint.",
        'llmagnet-llm-txt-generator',
      )}
    >
      <TabBar
        tabs={TABS}
        activeTab={active}
        onTabChange={selectTab}
        tablistId={tablistId}
        ariaLabel={__('AI clients', 'llmagnet-llm-txt-generator')}
        className="mt-0"
      />

      <div
        id={`${tablistId}-panel-${active}`}
        role="tabpanel"
        aria-labelledby={`${tablistId}-tab-${active}`}
        className="pt-4"
      >
        {active === 'claude' && (
          <>
            <Steps
              items={[
                __(
                  'Create a read token in the Access tokens card below.',
                  'llmagnet-llm-txt-generator',
                ),
                <>
                  {__(
                    "Open Claude Desktop's config: Settings → Developer → Edit Config (",
                    'llmagnet-llm-txt-generator',
                  )}
                  <code className="text-xs">claude_desktop_config.json</code>).
                </>,
                __(
                  'Paste the snippet (it uses the mcp-remote shim for Bearer auth).',
                  'llmagnet-llm-txt-generator',
                ),
                __('Restart Claude Desktop.', 'llmagnet-llm-txt-generator'),
              ]}
            />
            <Snippet
              client="claude"
              snippet={snippet}
              sessionToken={sessionToken}
              prompt={prompt}
              clientLabel={activeLabel}
            />
          </>
        )}

        {active === 'claude-code' && (
          <>
            <Steps
              items={[
                __('Create a read token below.', 'llmagnet-llm-txt-generator'),
                __('Run this in your terminal:', 'llmagnet-llm-txt-generator'),
              ]}
            />
            <Snippet
              client="claude-code"
              snippet={snippet}
              sessionToken={sessionToken}
              prompt={prompt}
              clientLabel={activeLabel}
            />
          </>
        )}

        {active === 'cursor' && (
          <>
            <Steps
              items={[
                __('Create a read token below.', 'llmagnet-llm-txt-generator'),
                <>
                  {__(
                    'Add the snippet to',
                    'llmagnet-llm-txt-generator',
                  )}{' '}
                  <code className="text-xs">~/.cursor/mcp.json</code>{' '}
                  {__(
                    '(or a project\'s',
                    'llmagnet-llm-txt-generator',
                  )}{' '}
                  <code className="text-xs">.cursor/mcp.json</code>).
                </>,
                __(
                  'Reload Cursor; the server appears under MCP settings.',
                  'llmagnet-llm-txt-generator',
                ),
              ]}
            />
            <Snippet
              client="cursor"
              snippet={snippet}
              sessionToken={sessionToken}
              prompt={prompt}
              clientLabel={activeLabel}
            />
          </>
        )}

        {active === 'chatgpt' && (
          <ChatGptGuide
            endpoint={endpoint}
            accessMode={accessMode}
            oauthEnabled={status.oauth?.enabled ?? false}
            onRequestPublicContent={onRequestPublicContent}
            onRequestEnableOAuth={onRequestEnableOAuth}
          />
        )}

        {active === 'vscode' && (
          <>
            <Steps
              items={[
                __('Create a read token below.', 'llmagnet-llm-txt-generator'),
                <>
                  {__('Add the snippet to', 'llmagnet-llm-txt-generator')}{' '}
                  <code className="text-xs">.vscode/mcp.json</code>{' '}
                  {__(
                    'in your workspace (Copilot agent mode).',
                    'llmagnet-llm-txt-generator',
                  )}
                </>,
              ]}
            />
            <Snippet
              client="vscode"
              snippet={snippet}
              sessionToken={sessionToken}
              prompt={prompt}
              clientLabel={activeLabel}
            />
          </>
        )}

        {active === 'openclaw' && (
          <>
            <Steps
              items={[
                __('Create a read token below.', 'llmagnet-llm-txt-generator'),
                <>
                  {__(
                    'Merge the snippet into',
                    'llmagnet-llm-txt-generator',
                  )}{' '}
                  <code className="text-xs">~/.openclaw/openclaw.json</code>{' '}
                  {__(
                    'under mcp.servers (OpenClaw supports remote HTTP MCP natively — no mcp-remote).',
                    'llmagnet-llm-txt-generator',
                  )}
                </>,
                <>
                  {__('Verify with', 'llmagnet-llm-txt-generator')}{' '}
                  <code className="text-xs">openclaw mcp doctor {SERVER_NAME} --probe</code>.
                </>,
              ]}
            />
            <Snippet
              client="openclaw"
              snippet={snippet}
              sessionToken={sessionToken}
              prompt={prompt}
              clientLabel={activeLabel}
            />
          </>
        )}

        {active === 'nanoclaw' && (
          <>
            <Steps
              items={[
                __('Create a read token below.', 'llmagnet-llm-txt-generator'),
                <>
                  {__('Run', 'llmagnet-llm-txt-generator')}{' '}
                  <code className="text-xs">ncl groups list</code>{' '}
                  {__(
                    'and copy the agent group ID.',
                    'llmagnet-llm-txt-generator',
                  )}
                </>,
                <>
                  {__(
                    'Run the command below, replacing',
                    'llmagnet-llm-txt-generator',
                  )}{' '}
                  <code className="text-xs">{GROUP_ID_PLACEHOLDER}</code>.
                </>,
                <>
                  {__('Restart the group:', 'llmagnet-llm-txt-generator')}{' '}
                  <code className="text-xs">ncl groups restart --id {GROUP_ID_PLACEHOLDER}</code>.
                </>,
              ]}
            />
            <Snippet
              client="nanoclaw"
              snippet={snippet}
              sessionToken={sessionToken}
              prompt={prompt}
              clientLabel={activeLabel}
            />
          </>
        )}

        {active === 'hermes' && (
          <>
            <Steps
              items={[
                __('Create a read token below.', 'llmagnet-llm-txt-generator'),
                <>
                  {__('Merge the snippet into', 'llmagnet-llm-txt-generator')}{' '}
                  <code className="text-xs">~/.hermes/config.yaml</code>{' '}
                  {__(
                    'under mcp_servers (Hermes supports remote HTTP MCP natively).',
                    'llmagnet-llm-txt-generator',
                  )}
                </>,
                <>
                  {__('Start Hermes with', 'llmagnet-llm-txt-generator')}{' '}
                  <code className="text-xs">hermes chat</code>
                  {', '}
                  {__('or type', 'llmagnet-llm-txt-generator')}{' '}
                  <code className="text-xs">/reload-mcp</code>{' '}
                  {__('if it is already running.', 'llmagnet-llm-txt-generator')}
                </>,
              ]}
            />
            <Snippet
              client="hermes"
              snippet={snippet}
              sessionToken={sessionToken}
              prompt={prompt}
              clientLabel={activeLabel}
            />
          </>
        )}

        {active === 'other' && (
          <>
            <div className="space-y-1 text-sm text-gray-700">
              <p>
                <span className="font-medium">
                  {__('Endpoint:', 'llmagnet-llm-txt-generator')}
                </span>{' '}
                <code dir="ltr" className="text-xs">{endpoint}</code>
              </p>
              <p>
                <span className="font-medium">
                  {__('Transport:', 'llmagnet-llm-txt-generator')}
                </span>{' '}
                {__('Streamable HTTP (stateless)', 'llmagnet-llm-txt-generator')}
              </p>
              <p>
                <span className="font-medium">
                  {__('Auth header:', 'llmagnet-llm-txt-generator')}
                </span>{' '}
                <code dir="ltr" className="text-xs">Authorization: Bearer {TOKEN_PLACEHOLDER}</code>
              </p>
              <p className="pt-1">{__('Smoke test with curl:', 'llmagnet-llm-txt-generator')}</p>
            </div>
            <Snippet client="other" snippet={snippet} sessionToken={sessionToken} />
            <p className="mt-3 text-xs text-gray-500">
              {__(
                'On WordPress 6.9+ with the official MCP Adapter plugin, these tools are also available at',
                'llmagnet-llm-txt-generator',
              )}{' '}
              <code dir="ltr">…/wp-json/mcp/mcp-adapter-default-server</code>{' '}
              {__('using an Application Password.', 'llmagnet-llm-txt-generator')}
            </p>
          </>
        )}
      </div>
    </McpCard>
  );
}

/**
 * ChatGPT guidance (§11.4). Custom connectors don't support custom headers, so
 * Bearer tokens can't be used — they require OAuth or no-auth. When the
 * on-plugin OAuth 2.1 server is enabled, the recommended path is a private,
 * authenticated connection (any access mode); otherwise we fall back to the
 * `public_content` + no-auth path.
 */
function ChatGptGuide({
  endpoint,
  accessMode,
  oauthEnabled,
  onRequestPublicContent,
  onRequestEnableOAuth,
}: {
  endpoint: string;
  accessMode: McpAccessMode;
  oauthEnabled: boolean;
  onRequestPublicContent: () => void;
  onRequestEnableOAuth: () => void;
}) {
  const publicModeOn = accessMode === 'public_content' || accessMode === 'public_read';

  if (oauthEnabled) {
    return (
      <div className="space-y-3 text-sm text-gray-700">
        <div className="rounded-md border border-green-200 bg-green-50 p-3 text-green-900">
          <p className="font-medium">
            {__('Private connection ready — OAuth is on ✔', 'llmagnet-llm-txt-generator')}
          </p>
          <p className="mt-1 text-xs leading-relaxed">
            {__(
              "ChatGPT custom connectors can't send a Bearer header, so they use OAuth instead. This server now runs its own OAuth 2.1 sign-in, so you can connect privately — no need to make any content public. You stay in control: you approve the connection on a consent screen and can revoke it anytime.",
              'llmagnet-llm-txt-generator',
            )}
          </p>
        </div>

        <Steps
          items={[
            __(
              'In ChatGPT, open Settings → Connectors (enable Developer mode) → Add custom connector.',
              'llmagnet-llm-txt-generator',
            ),
            <>
              {__('Paste the endpoint URL:', 'llmagnet-llm-txt-generator')}{' '}
              <code dir="ltr" className="text-xs">{endpoint}</code>
            </>,
            __(
              'Set Authentication to "OAuth". ChatGPT discovers the sign-in automatically.',
              'llmagnet-llm-txt-generator',
            ),
            __(
              'You\u2019ll be sent to this site to sign in and approve the connection (pick read-only or read + write).',
              'llmagnet-llm-txt-generator',
            ),
            __(
              'ChatGPT connects and gets your tools. Revoke anytime from the Access tokens / Connections card below.',
              'llmagnet-llm-txt-generator',
            ),
          ]}
        />

        <p className="text-xs text-gray-500">
          {__(
            "Tip: ChatGPT's general-purpose custom connectors require a paid plan with Developer mode. The consent screen and token issuance are handled entirely by your site.",
            'llmagnet-llm-txt-generator',
          )}
        </p>
      </div>
    );
  }

  return (
    <div className="space-y-3 text-sm text-gray-700">
      <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-amber-900">
        <p className="font-medium">
          {__('Heads up — ChatGPT works differently', 'llmagnet-llm-txt-generator')}
        </p>
        <p className="mt-1 text-xs leading-relaxed">
          {__(
            "ChatGPT custom connectors don't support custom headers, so Bearer tokens can't be used. Connectors require OAuth (currently turned off for this server — enable it in settings to connect privately) or no-auth. Deep-research connectors also need search/fetch-style tools — this server ships search_content and get_content_markdown for exactly that. ✔",
            'llmagnet-llm-txt-generator',
          )}
        </p>
      </div>

      {publicModeOn ? (
        <>
          <p className="text-xs text-green-700 font-medium">
            {sprintf(
              __(
                'Public access is on (%1$s) — ChatGPT can connect without authentication.',
                'llmagnet-llm-txt-generator',
              ),
              accessMode === 'public_read'
                ? __('Public read', 'llmagnet-llm-txt-generator')
                : __('Public content', 'llmagnet-llm-txt-generator'),
            )}
          </p>
          <Steps
            items={[
              __(
                'In ChatGPT, open Settings → Connectors (developer mode) → Add custom connector.',
                'llmagnet-llm-txt-generator',
              ),
              <>
                {__('Paste the endpoint URL:', 'llmagnet-llm-txt-generator')}{' '}
                <code dir="ltr" className="text-xs">{endpoint}</code>
              </>,
              __('Set Authentication to "None".', 'llmagnet-llm-txt-generator'),
              __(
                'ChatGPT gets the content and site-info tools (published, public data only).',
                'llmagnet-llm-txt-generator',
              ),
            ]}
          />
          {accessMode === 'public_content' && (
            <p className="text-xs text-gray-500">
              {__(
                'Analytics tools (scores, bot traffic) are not exposed in Public content mode. Enable OAuth above for a private connection with analytics, or switch to Public read (anyone can read analytics).',
                'llmagnet-llm-txt-generator',
              )}
            </p>
          )}
        </>
      ) : (
        <>
          <p>
            {__(
              'Your access mode is Private, so ChatGPT cannot connect without authentication. Enable OAuth for a private connection (recommended), or switch to Public content access so anyone can read published content via MCP.',
              'llmagnet-llm-txt-generator',
            )}
          </p>
          <div className="flex flex-wrap gap-2">
            <Button type="button" variant="default" size="sm" onClick={onRequestEnableOAuth}>
              {__('Enable OAuth', 'llmagnet-llm-txt-generator')}
            </Button>
            <Button type="button" variant="outline" size="sm" onClick={onRequestPublicContent}>
              {__('Enable public content access', 'llmagnet-llm-txt-generator')}
            </Button>
          </div>
        </>
      )}

      <p className="text-xs text-gray-500">
        {__(
          'For analytics in ChatGPT without opening analytics to the world, enable OAuth above and connect with Authentication set to "OAuth".',
          'llmagnet-llm-txt-generator',
        )}
      </p>
    </div>
  );
}
