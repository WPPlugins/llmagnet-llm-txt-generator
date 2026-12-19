/**
 * Per-domain findings accordion with severity icons and Fix buttons.
 * Fix buttons call POST /agent-audit/fix; manual fixes show a guidance
 * label, and not-yet-built features show "Coming soon".
 */
import { useState } from 'react';
import {
  AlertTriangle,
  CheckCircle2,
  ChevronDown,
  Clock,
  ExternalLink,
  Loader2,
  MinusCircle,
  Wrench,
  XCircle,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { DomainScore, Finding, FindingStatus } from './types';
import { __, _n, sprintf } from '../../lib/i18n';

function StatusIcon({ status }: { status: FindingStatus }) {
  switch (status) {
    case 'pass':
      return (
        <CheckCircle2
          className="h-4 w-4 text-green-500 shrink-0"
          aria-label={__('Pass', 'llmagnet-llm-txt-generator')}
        />
      );
    case 'handled_externally':
      return (
        <ExternalLink
          className="h-4 w-4 text-green-500 shrink-0"
          aria-label={__('Handled externally', 'llmagnet-llm-txt-generator')}
        />
      );
    case 'warn':
      return (
        <AlertTriangle
          className="h-4 w-4 text-amber-500 shrink-0"
          aria-label={__('Warning', 'llmagnet-llm-txt-generator')}
        />
      );
    case 'fail':
      return (
        <XCircle
          className="h-4 w-4 text-red-500 shrink-0"
          aria-label={__('Fail', 'llmagnet-llm-txt-generator')}
        />
      );
    default:
      return (
        <MinusCircle
          className="h-4 w-4 text-gray-300 shrink-0"
          aria-label={__('Not applicable', 'llmagnet-llm-txt-generator')}
        />
      );
  }
}

function FindingRow({
  finding,
  fixing,
  onFix,
}: {
  finding: Finding;
  fixing: boolean;
  onFix: (checkId: string) => void;
}) {
  const needsAction = finding.status === 'fail' || finding.status === 'warn';
  const fix = finding.fix;

  return (
    <div className="flex items-start gap-3 py-3 px-4 border-t border-gray-100">
      <div className="mt-0.5">
        <StatusIcon status={finding.status} />
      </div>
      <div className="flex-1 min-w-0">
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-sm font-medium text-gray-900">{finding.label}</span>
        </div>
        <p className="mt-0.5 text-xs text-gray-500">{finding.description}</p>
        {finding.details && (
          <p className="mt-1 text-xs text-gray-600 bg-gray-50 rounded px-2 py-1 inline-block">
            {finding.details}
          </p>
        )}
      </div>
      <div className="shrink-0">
        {needsAction && fix.type === 'link' && fix.url && (
          <Button variant="outline" size="sm" asChild>
            <a href={fix.url}>
              <ExternalLink className="h-3.5 w-3.5 mr-1.5" />
              {fix.label}
            </a>
          </Button>
        )}
        {needsAction && fix.available && fix.action && (
          <Button variant="default" size="sm" disabled={fixing} onClick={() => onFix(finding.id)}>
            {fixing ? (
              <Loader2 className="h-3.5 w-3.5 mr-1.5 animate-spin" />
            ) : (
              <Wrench className="h-3.5 w-3.5 mr-1.5" />
            )}
            {fix.label}
          </Button>
        )}
        {needsAction && !fix.available && fix.type !== 'auto' && fix.type !== 'toggle' && (
          <span className="inline-flex items-center gap-1 text-xs text-gray-400">
            {fix.coming_soon ? (
              <>
                <Clock className="h-3.5 w-3.5" />{' '}
                {__('Coming soon', 'llmagnet-llm-txt-generator')}
              </>
            ) : (
              <>
                {sprintf(__('Manual: %s', 'llmagnet-llm-txt-generator'), fix.label)}
              </>
            )}
          </span>
        )}
      </div>
    </div>
  );
}

interface FindingsAccordionProps {
  domains: DomainScore[];
  findings: Finding[];
  fixingId: string | null;
  onFix: (checkId: string) => void;
}

export function FindingsAccordion({ domains, findings, fixingId, onFix }: FindingsAccordionProps) {
  const [openId, setOpenId] = useState<string | null>(null);

  return (
    <div className="space-y-3">
      {domains.map((domain) => {
        const domainFindings = findings.filter((finding) => finding.domain === domain.id);
        if (domainFindings.length === 0) {
          return null;
        }
        const failing = domainFindings.filter(
          (finding) => finding.status === 'fail' || finding.status === 'warn',
        ).length;
        const isOpen = openId === domain.id;

        return (
          <div key={domain.id} className="bg-white border border-gray-200 rounded-lg shadow-sm">
            <button
              type="button"
              className="w-full flex items-center justify-between px-4 py-3 text-left"
              aria-expanded={isOpen}
              onClick={() => setOpenId((prev) => (prev === domain.id ? null : domain.id))}
            >
              <span className="text-sm font-semibold text-gray-900">{domain.label}</span>
              <div className="flex items-center gap-3">
                {failing > 0 ? (
                  <span className="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs font-medium">
                    {sprintf(
                      _n('%d to improve', '%d to improve', failing, 'llmagnet-llm-txt-generator'),
                      failing,
                    )}
                  </span>
                ) : (
                  <span className="rounded-full bg-green-100 text-green-800 px-2 py-0.5 text-xs font-medium">
                    {__('All good', 'llmagnet-llm-txt-generator')}
                  </span>
                )}
                <span className="text-sm font-semibold text-gray-700 tabular-nums">{domain.score}/100</span>
                <ChevronDown
                  className={`h-4 w-4 text-gray-400 transition-transform ${isOpen ? 'rotate-180' : ''}`}
                />
              </div>
            </button>
            {isOpen && (
              <div>
                {domainFindings.map((finding) => (
                  <FindingRow
                    key={finding.id}
                    finding={finding}
                    fixing={fixingId === finding.id}
                    onFix={onFix}
                  />
                ))}
              </div>
            )}
          </div>
        );
      })}
    </div>
  );
}
