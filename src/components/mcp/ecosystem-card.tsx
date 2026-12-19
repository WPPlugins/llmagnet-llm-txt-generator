/**
 * WordPress ecosystem card (mcp-ai-spec §6.2.5):
 * Abilities API availability, MCP Adapter plugin detection, outbound story.
 */
import { CheckCircle2, ExternalLink, MinusCircle } from 'lucide-react';
import type { McpStatus } from './types';
import { McpCard } from './card';
import { CopyButton } from './copy-button';
import { __, sprintf } from '../../lib/i18n';

export function EcosystemCard({ status }: { status: McpStatus }) {
  const { abilities, adapter } = status;

  return (
    <McpCard
      title={__('WordPress ecosystem', 'llmagnet-llm-txt-generator')}
      description={__(
        'LLMagnet tools are also exposed as standard WordPress Abilities, so any WP-native AI agent can use them.',
        'llmagnet-llm-txt-generator',
      )}
    >
      <ul className="space-y-3">
        <li className="flex items-start gap-3">
          {abilities.available ? (
            <CheckCircle2 className="h-4 w-4 flex-shrink-0 text-green-600" aria-hidden />
          ) : (
            <MinusCircle className="h-4 w-4 flex-shrink-0 text-gray-400" aria-hidden />
          )}
          <div className="min-w-0 text-sm">
            <p className="m-0 font-medium text-gray-900">
              {__('Abilities API', 'llmagnet-llm-txt-generator')}
            </p>
            {abilities.available ? (
              <p className="text-gray-600">
                {sprintf(
                  __(
                    'Available (WordPress %1$s) — %2$d LLMagnet abilities registered under the',
                    'llmagnet-llm-txt-generator',
                  ),
                  abilities.wp_version,
                  abilities.count,
                )}{' '}
                <code dir="ltr" className="text-xs">llmagnet/</code>{' '}
                {__('namespace.', 'llmagnet-llm-txt-generator')}
              </p>
            ) : (
              <p className="text-gray-600">
                {sprintf(
                  __(
                    'Not available on WordPress %1$s. The Abilities API ships with WordPress 6.9+ — update WordPress to expose LLMagnet tools as native abilities.',
                    'llmagnet-llm-txt-generator',
                  ),
                  abilities.wp_version,
                )}
              </p>
            )}
          </div>
        </li>

        <li className="flex items-start gap-3">
          {adapter.detected ? (
            <CheckCircle2 className="h-4 w-4 flex-shrink-0 text-green-600" aria-hidden />
          ) : (
            <MinusCircle className="h-4 w-4 flex-shrink-0 text-gray-400" aria-hidden />
          )}
          <div className="min-w-0 text-sm">
            <p className="m-0 font-medium text-gray-900">
              {__('MCP Adapter plugin', 'llmagnet-llm-txt-generator')}
            </p>
            {adapter.detected ? (
              <div className="text-gray-600">
                <p>
                  {__(
                    "Detected — LLMagnet abilities are also reachable through the adapter's endpoint with an Application Password:",
                    'llmagnet-llm-txt-generator',
                  )}
                </p>
                {adapter.endpoint && (
                  <div className="mt-1.5 flex items-center gap-2">
                    <code
                      dir="ltr"
                      className="min-w-0 flex-1 truncate rounded bg-gray-100 px-2 py-1 text-xs"
                    >
                      {adapter.endpoint}
                    </code>
                    <CopyButton text={adapter.endpoint} />
                  </div>
                )}
              </div>
            ) : (
              <p className="text-gray-600">
                {__(
                  "Not detected. The official adapter exposes all WordPress abilities (including LLMagnet's) over a second MCP endpoint.",
                  'llmagnet-llm-txt-generator',
                )}{' '}
                <a
                  href="https://github.com/WordPress/mcp-adapter"
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1 text-[#9333ea] hover:underline"
                >
                  {__('Learn more', 'llmagnet-llm-txt-generator')}
                  <ExternalLink className="h-3 w-3" aria-hidden />
                </a>
              </p>
            )}
          </div>
        </li>
      </ul>
    </McpCard>
  );
}
