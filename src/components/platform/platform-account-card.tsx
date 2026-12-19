import { useCallback, useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __, sprintf } from '@/lib/i18n';
import { connectPlatform, disconnectPlatform, getPlatformStatus, type PlatformStatus } from './api';

// The admin stylesheet's scoped reset zeroes every border width, so borders here use `!border`.
const CARD_SHADOW = '0px 5.4px 10.79px 0px rgba(0, 0, 0, 0.03)';

function formatTime(unixSeconds: number): string {
  return new Date(unixSeconds * 1000).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

function StatusLine({ tone, children }: { tone: 'green' | 'yellow'; children: React.ReactNode }) {
  return (
    <div className="flex items-center gap-2 text-sm text-gray-700">
      <span
        aria-hidden="true"
        className={`inline-block h-2 w-2 shrink-0 rounded-full ${tone === 'green' ? 'bg-green-500' : 'bg-yellow-500'}`}
      />
      <span>{children}</span>
    </div>
  );
}

/**
 * "LLMagnet account" on the Bot Analytics screen: connects this site to an
 * LLMagnet account with a pasted connection code, so AI bot visits show there
 * too. Until someone connects, the site reports nothing.
 */
export function PlatformAccountCard() {
  const [status, setStatus] = useState<PlatformStatus | null>(null);
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState<'connect' | 'disconnect' | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    getPlatformStatus()
      .then((next) => {
        if (!cancelled) setStatus(next);
      })
      .catch(() => {
        // The card is an extra on this screen: when its status can't be read it stays hidden.
      });
    return () => {
      cancelled = true;
    };
  }, []);

  const connect = useCallback(
    async (event: React.FormEvent) => {
      event.preventDefault();
      const pasted = code.trim();
      if (!pasted || busy) return;
      setBusy('connect');
      setError(null);
      try {
        setStatus(await connectPlatform(pasted));
        setCode('');
      } catch (err) {
        setError(err instanceof Error ? err.message : __('The site could not be connected.', 'llmagnet-llm-txt-generator'));
      } finally {
        setBusy(null);
      }
    },
    [busy, code],
  );

  const disconnect = useCallback(async () => {
    if (busy) return;
    setBusy('disconnect');
    setError(null);
    try {
      setStatus(await disconnectPlatform());
    } catch (err) {
      setError(err instanceof Error ? err.message : __('The site could not be disconnected.', 'llmagnet-llm-txt-generator'));
    } finally {
      setBusy(null);
    }
  }, [busy]);

  if (!status?.supported) return null;

  const connected = status.state === 'connected';

  return (
    <section
      aria-labelledby="llmagnet-platform-account-title"
      className="!border !border-gray-200 bg-white rounded-lg p-5 mt-6 flex flex-col gap-4"
      style={{ boxShadow: CARD_SHADOW }}
    >
      <div>
        <h3 id="llmagnet-platform-account-title" className="text-base font-semibold text-[#1B0C27] m-0">
          {__('LLMagnet account', 'llmagnet-llm-txt-generator')}
        </h3>
        <p className="text-sm text-gray-500 mt-1 mb-0 max-w-3xl">
          {__(
            'Connect this site to your LLMagnet account to see these AI bot visits there too, next to what AI answers say about your brand. Once connected, the site reports each AI bot visit to LLMagnet: the bot’s user agent, the page address without its query string, the response status, and the bot’s IP address, which LLMagnet uses to check the bot is real and then discards. Nothing about your visitors is sent.',
            'llmagnet-llm-txt-generator',
          )}
        </p>
      </div>

      {connected ? (
        <>
          <StatusLine tone="green">
            {sprintf(
              /* translators: %s: host name, e.g. app.llmagnet.com */
              __('Connected to %s', 'llmagnet-llm-txt-generator'),
              status.host,
            )}
            {' · '}
            {status.lastSentAt
              ? sprintf(
                  /* translators: %s: date and time */
                  __('last report %s', 'llmagnet-llm-txt-generator'),
                  formatTime(status.lastSentAt),
                )
              : __('no report sent yet', 'llmagnet-llm-txt-generator')}
          </StatusLine>
          {status.lastError ? (
            <p className="text-sm text-yellow-800 bg-yellow-50 !border !border-yellow-200 rounded-md px-3 py-2 m-0">
              {status.lastError === 'http_401' || status.lastError === 'http_404'
                ? __(
                    'LLMagnet did not accept the last report. If the connection was removed or replaced in your LLMagnet account, disconnect here and connect again with a new code.',
                    'llmagnet-llm-txt-generator',
                  )
                : __('The last report did not reach LLMagnet. The visits are kept and sent again shortly.', 'llmagnet-llm-txt-generator')}
            </p>
          ) : null}
          {status.pageCache ? (
            <p className="text-sm text-gray-600 m-0 max-w-3xl">
              {__(
                'This site serves cached pages. A bot that gets a cached page never reaches WordPress, so that visit is not counted here or in LLMagnet.',
                'llmagnet-llm-txt-generator',
              )}
            </p>
          ) : null}
          <div>
            <Button type="button" variant="outline" size="sm" className="!border !border-gray-300" disabled={busy !== null} onClick={disconnect}>
              {busy === 'disconnect'
                ? __('Disconnecting…', 'llmagnet-llm-txt-generator')
                : __('Disconnect', 'llmagnet-llm-txt-generator')}
            </Button>
          </div>
        </>
      ) : (
        <form onSubmit={connect} className="flex flex-col gap-3">
          {status.state === 'rejected' ? (
            <StatusLine tone="yellow">
              {__(
                'LLMagnet stopped accepting this site’s reports, so the site stopped sending them. Connect again with a new code.',
                'llmagnet-llm-txt-generator',
              )}
            </StatusLine>
          ) : null}
          <label htmlFor="llmagnet-platform-code" className="text-sm font-medium text-[#1B0C27]">
            {__('Connection code', 'llmagnet-llm-txt-generator')}
          </label>
          <div className="flex flex-wrap gap-2">
            <Input
              id="llmagnet-platform-code"
              type="text"
              name="llmagnet-platform-code"
              autoComplete="off"
              spellCheck={false}
              className="max-w-xl font-mono text-xs"
              placeholder="lmc_…"
              value={code}
              onChange={(event) => setCode(event.target.value)}
              aria-describedby="llmagnet-platform-code-help"
            />
            <Button type="submit" disabled={busy !== null || !code.trim()}>
              {busy === 'connect' ? __('Connecting…', 'llmagnet-llm-txt-generator') : __('Connect', 'llmagnet-llm-txt-generator')}
            </Button>
          </div>
          <p id="llmagnet-platform-code-help" className="text-sm text-gray-500 m-0">
            {__(
              'In your LLMagnet account open Site readiness → AI bots, choose WordPress plugin, and copy the connection code.',
              'llmagnet-llm-txt-generator',
            )}
          </p>
        </form>
      )}

      {error ? (
        <p role="alert" className="text-sm text-red-700 m-0">
          {error}
        </p>
      ) : null}
    </section>
  );
}
