import { useEffect, useRef, useState } from 'react';
import { MoreHorizontal, RefreshCw } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { IconButton } from '@/components/ui/icon-button';
import ga4Icon from '@/assets/images/ga4-icon.png';
import gscIcon from '@/assets/images/gsc-icon.png';
import type { ConnectionSource, SourceStatus } from './types';
import { formatPropertyLabel } from './format-property-label';
import { __ } from '../../lib/i18n';

const CARD_SHADOW = '0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)';

interface ConnectionCardsProps {
  ga4: SourceStatus;
  gsc: SourceStatus;
  oauthConfigured: boolean;
  oauthMode: 'broker' | 'direct';
  oauthBlocker: string | null;
  connecting: ConnectionSource | null;
  onConnect: (source: ConnectionSource) => void;
  onDisconnect: (source: ConnectionSource) => void;
  onChangeProperty: (source: ConnectionSource) => void;
  onRefresh?: () => void;
}

function StatusDot({ tone }: { tone: 'green' | 'yellow' | 'gray' }) {
  const colors = {
    green: '#22c55e',
    yellow: '#eab308',
    gray: '#9ca3af',
  };
  return (
    <span
      aria-hidden
      style={{
        width: 8,
        height: 8,
        borderRadius: '50%',
        background: colors[tone],
        flexShrink: 0,
      }}
    />
  );
}

function ServiceLogo({ source }: { source: ConnectionSource }) {
  return (
    <img
      src={source === 'ga4' ? ga4Icon : gscIcon}
      alt=""
      width={40}
      height={40}
      style={{ flexShrink: 0, display: 'block' }}
    />
  );
}

function formatLastSync(iso: string | null): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return null;
  const hours = Math.max(1, Math.round((Date.now() - d.getTime()) / 3_600_000));
  return hours === 1
    ? __('synced 1h ago', 'llmagnet-llm-txt-generator')
    : `${__('synced', 'llmagnet-llm-txt-generator')} ${hours}${__('h ago', 'llmagnet-llm-txt-generator')}`;
}

function sourceDotTone(status: SourceStatus): 'green' | 'yellow' | 'gray' {
  if (status.connected) return 'green';
  if (status.pending_pick) return 'yellow';
  return 'gray';
}

function SourceBarItem({
  source,
  shortLabel,
  status,
}: {
  source: ConnectionSource;
  shortLabel: string;
  status: SourceStatus;
}) {
  const lastSync = formatLastSync(status.last_sync);
  const connected = status.connected;
  const pending = status.pending_pick;

  let detail = __('not connected', 'llmagnet-llm-txt-generator');
  if (connected && status.property_name) {
    detail = formatPropertyLabel(status.property_name);
  } else if (pending) {
    detail = __('choose property', 'llmagnet-llm-txt-generator');
  }

  return (
    <span className="inline-flex items-center gap-2 text-sm text-[#1B0C27]">
      <ServiceLogo source={source} />
      <StatusDot tone={sourceDotTone(status)} />
      <span>
        <span className="font-medium">{shortLabel}</span>
        <span className="text-gray-500"> · {detail}</span>
        {connected && lastSync ? <span className="text-gray-400 text-xs ml-1">{lastSync}</span> : null}
      </span>
    </span>
  );
}

const MENU_ITEM_CLASS =
  'flex w-full items-center px-3 py-2 text-sm text-gray-700 hover:bg-gray-100 bg-transparent border-none cursor-pointer text-left disabled:opacity-50 disabled:cursor-not-allowed';

function SourcesOverflowMenu({
  ga4,
  gsc,
  connecting,
  onConnect,
  onDisconnect,
  onChangeProperty,
}: {
  ga4: SourceStatus;
  gsc: SourceStatus;
  connecting: ConnectionSource | null;
  onConnect: (source: ConnectionSource) => void;
  onDisconnect: (source: ConnectionSource) => void;
  onChangeProperty: (source: ConnectionSource) => void;
}) {
  const [open, setOpen] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);
  const ga4Ready = ga4.connected || ga4.pending_pick;
  const gscReady = gsc.connected || gsc.pending_pick;
  const showConnectGsc = !gscReady && ga4Ready;
  const showConnectGa4 = !ga4Ready && gscReady;
  const showChooseGa4 = ga4.pending_pick;
  const showChooseGsc = gsc.pending_pick;
  const hasPrimary = showConnectGsc || showConnectGa4 || showChooseGa4 || showChooseGsc;
  const hasDisconnect = ga4Ready || gscReady;

  useEffect(() => {
    if (!open) {
      return;
    }
    const onPointerDown = (event: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', onPointerDown);
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('mousedown', onPointerDown);
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [open]);

  const run = (action: () => void) => {
    setOpen(false);
    action();
  };

  return (
    <div className="relative" ref={menuRef}>
      <IconButton
        type="button"
        aria-label={__('Connection actions', 'llmagnet-llm-txt-generator')}
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => setOpen((prev) => !prev)}
      >
        <MoreHorizontal className="h-4 w-4" aria-hidden />
      </IconButton>
      {open && (
        <div
          role="menu"
          className="absolute right-0 mt-1 min-w-[220px] bg-white rounded-md shadow-lg z-20 border border-gray-200 py-1"
        >
          {showConnectGsc && (
            <button
              type="button"
              role="menuitem"
              className={MENU_ITEM_CLASS}
              disabled={connecting === 'gsc'}
              onClick={() => run(() => onConnect('gsc'))}
            >
              {connecting === 'gsc'
                ? __('Redirecting…', 'llmagnet-llm-txt-generator')
                : __('Connect Search Console', 'llmagnet-llm-txt-generator')}
            </button>
          )}
          {showConnectGa4 && (
            <button
              type="button"
              role="menuitem"
              className={MENU_ITEM_CLASS}
              disabled={connecting === 'ga4'}
              onClick={() => run(() => onConnect('ga4'))}
            >
              {connecting === 'ga4'
                ? __('Redirecting…', 'llmagnet-llm-txt-generator')
                : __('Connect GA4', 'llmagnet-llm-txt-generator')}
            </button>
          )}
          {showChooseGa4 && (
            <button
              type="button"
              role="menuitem"
              className={MENU_ITEM_CLASS}
              onClick={() => run(() => onChangeProperty('ga4'))}
            >
              {__('Choose GA4 property', 'llmagnet-llm-txt-generator')}
            </button>
          )}
          {showChooseGsc && (
            <button
              type="button"
              role="menuitem"
              className={MENU_ITEM_CLASS}
              onClick={() => run(() => onChangeProperty('gsc'))}
            >
              {__('Choose Search Console site', 'llmagnet-llm-txt-generator')}
            </button>
          )}
          {hasPrimary && hasDisconnect && <div className="my-1 border-t border-gray-100" role="separator" />}
          {ga4Ready && (
            <button
              type="button"
              role="menuitem"
              className={MENU_ITEM_CLASS}
              onClick={() => run(() => onDisconnect('ga4'))}
            >
              {__('Disconnect GA4', 'llmagnet-llm-txt-generator')}
            </button>
          )}
          {gscReady && (
            <button
              type="button"
              role="menuitem"
              className={MENU_ITEM_CLASS}
              onClick={() => run(() => onDisconnect('gsc'))}
            >
              {__('Disconnect Search Console', 'llmagnet-llm-txt-generator')}
            </button>
          )}
        </div>
      )}
    </div>
  );
}

function SourcesBar({
  ga4,
  gsc,
  connecting,
  onConnect,
  onDisconnect,
  onChangeProperty,
  onRefresh,
}: {
  ga4: SourceStatus;
  gsc: SourceStatus;
  connecting: ConnectionSource | null;
  onConnect: (source: ConnectionSource) => void;
  onDisconnect: (source: ConnectionSource) => void;
  onChangeProperty: (source: ConnectionSource) => void;
  onRefresh?: () => void;
}) {
  const bothConnected = ga4.connected && gsc.connected;

  return (
    <div
      className="border border-gray-200 bg-[#F9FAFB] rounded-lg px-5 py-3 flex flex-wrap items-center justify-between gap-3"
      style={{ boxShadow: CARD_SHADOW }}
    >
      <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
        <SourceBarItem source="ga4" shortLabel="GA4" status={ga4} />
        <SourceBarItem source="gsc" shortLabel={__('Search Console', 'llmagnet-llm-txt-generator')} status={gsc} />
      </div>
      <div className="flex items-center gap-0.5">
        {bothConnected && onRefresh && (
          <IconButton
            type="button"
            aria-label={__('Refresh', 'llmagnet-llm-txt-generator')}
            title={__('Refresh', 'llmagnet-llm-txt-generator')}
            onClick={onRefresh}
          >
            <RefreshCw className="h-4 w-4" aria-hidden />
          </IconButton>
        )}
        <SourcesOverflowMenu
          ga4={ga4}
          gsc={gsc}
          connecting={connecting}
          onConnect={onConnect}
          onDisconnect={onDisconnect}
          onChangeProperty={onChangeProperty}
        />
      </div>
    </div>
  );
}

function SourceCard({
  source,
  title,
  subtitle,
  status,
  oauthBlocker,
  connecting,
  onConnect,
  onDisconnect,
  onChangeProperty,
}: {
  source: ConnectionSource;
  title: string;
  subtitle: string;
  status: SourceStatus;
  oauthBlocker: string | null;
  connecting: ConnectionSource | null;
  onConnect: (source: ConnectionSource) => void;
  onDisconnect: (source: ConnectionSource) => void;
  onChangeProperty: (source: ConnectionSource) => void;
}) {
  const isConnected = status.connected;
  const isPending = status.pending_pick;
  const lastSync = formatLastSync(status.last_sync);

  let dotTone: 'green' | 'yellow' | 'gray' = 'gray';
  let statusLabel = __('Not connected', 'llmagnet-llm-txt-generator');
  if (isConnected) {
    dotTone = 'green';
    statusLabel = __('Connected', 'llmagnet-llm-txt-generator');
  } else if (isPending) {
    dotTone = 'yellow';
    statusLabel = __('Choose property', 'llmagnet-llm-txt-generator');
  }

  return (
    <div
      className="border border-gray-200 bg-white rounded-lg p-5 flex flex-col gap-4"
      style={{ boxShadow: CARD_SHADOW }}
    >
      <div className="flex items-start gap-3">
        <ServiceLogo source={source} />
        <div className="min-w-0 flex-1">
          <h3 className="text-base font-semibold text-[#1B0C27] m-0">{title}</h3>
          {isConnected && status.property_name ? (
            <p className="text-sm text-gray-500 mt-1 mb-0">
              {formatPropertyLabel(status.property_name)}
              {lastSync ? ` · ${lastSync}` : ''}
            </p>
          ) : (
            <p className="text-sm text-gray-500 mt-1 mb-0">{subtitle}</p>
          )}
        </div>
      </div>

      <div className="flex items-center gap-2 text-sm text-gray-600">
        <StatusDot tone={dotTone} />
        <span>{statusLabel}</span>
      </div>

      {isConnected ? (
        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="outline" size="sm" className="w-full" onClick={() => onChangeProperty(source)}>
            {source === 'ga4'
              ? __('Change property', 'llmagnet-llm-txt-generator')
              : __('Change site', 'llmagnet-llm-txt-generator')}
          </Button>
          <Button type="button" variant="ghost" size="sm" onClick={() => onDisconnect(source)}>
            {__('Disconnect', 'llmagnet-llm-txt-generator')}
          </Button>
        </div>
      ) : isPending ? (
        <div className="flex flex-col gap-2">
          <Button type="button" className="w-full" onClick={() => onChangeProperty(source)}>
            {source === 'ga4'
              ? __('Choose GA4 property', 'llmagnet-llm-txt-generator')
              : __('Choose Search Console site', 'llmagnet-llm-txt-generator')}
          </Button>
          <Button type="button" variant="ghost" size="sm" onClick={() => onDisconnect(source)}>
            {__('Disconnect', 'llmagnet-llm-txt-generator')}
          </Button>
        </div>
      ) : (
        <Button
          type="button"
          className="w-full"
          disabled={connecting === source}
          onClick={() => onConnect(source)}
        >
          {connecting === source
            ? __('Redirecting…', 'llmagnet-llm-txt-generator')
            : source === 'ga4'
              ? __('Connect GA4', 'llmagnet-llm-txt-generator')
              : __('Connect Search Console', 'llmagnet-llm-txt-generator')}
        </Button>
      )}

      {oauthBlocker && !isConnected && !isPending && (
        <p className="text-xs text-[#5B21B6] bg-[#F5F3FF] border border-[#DDD6FE] rounded-md p-2 mb-0">
          {oauthBlocker}
        </p>
      )}
    </div>
  );
}

export function ConnectionCards(props: ConnectionCardsProps) {
  const showSourcesBar =
    props.ga4.connected ||
    props.gsc.connected ||
    props.ga4.pending_pick ||
    props.gsc.pending_pick;

  if (showSourcesBar) {
    return (
      <SourcesBar
        ga4={props.ga4}
        gsc={props.gsc}
        connecting={props.connecting}
        onConnect={props.onConnect}
        onDisconnect={props.onDisconnect}
        onChangeProperty={props.onChangeProperty}
        onRefresh={props.onRefresh}
      />
    );
  }

  return (
    <div
      className="border border-gray-200 bg-white rounded-lg p-6"
      style={{ boxShadow: CARD_SHADOW }}
    >
      <h2 className="text-lg font-semibold text-[#1B0C27] m-0">
        {__('Connect your Google sources', 'llmagnet-llm-txt-generator')}
      </h2>
      <p className="text-sm text-gray-500 mt-2 mb-5 max-w-2xl">
        {props.oauthMode === 'broker'
          ? __(
              'LLMagnet reads AI / referral traffic from GA4 and query / page insights from Search Console. Connect uses LLMagnet secure Google Connect — you sign in with Google; no Google Cloud project or OAuth secrets in wp-config.',
              'llmagnet-llm-txt-generator',
            )
          : __(
              'LLMagnet reads AI / referral traffic from GA4 and query / page insights from Search Console. Local dev mode: direct Google OAuth via wp-config credentials.',
              'llmagnet-llm-txt-generator',
            )}
      </p>
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        <SourceCard
          source="ga4"
          title={__('Google Analytics 4', 'llmagnet-llm-txt-generator')}
          subtitle={__('AI chat & referral sessions', 'llmagnet-llm-txt-generator')}
          status={props.ga4}
          oauthBlocker={props.oauthBlocker}
          connecting={props.connecting}
          onConnect={props.onConnect}
          onDisconnect={props.onDisconnect}
          onChangeProperty={props.onChangeProperty}
        />
        <SourceCard
          source="gsc"
          title={__('Google Search Console', 'llmagnet-llm-txt-generator')}
          subtitle={__('Queries, pages, generative search', 'llmagnet-llm-txt-generator')}
          status={props.gsc}
          oauthBlocker={props.oauthBlocker}
          connecting={props.connecting}
          onConnect={props.onConnect}
          onDisconnect={props.onDisconnect}
          onChangeProperty={props.onChangeProperty}
        />
      </div>
      {props.oauthBlocker && !props.oauthConfigured && (
        <p className="text-sm text-[#5B21B6] bg-[#F5F3FF] border border-[#DDD6FE] rounded-md p-3 mt-4 mb-0">
          {props.oauthBlocker}
        </p>
      )}
    </div>
  );
}
