import { useEffect, useRef, useState } from 'react';
import { CheckCircle, Download, Loader2, Mail, XCircle } from 'lucide-react';
import type { jsPDF } from 'jspdf';
import { Button } from '@/components/ui/button';
import { arrayBufferToBase64 } from '@/lib/report-pdf';
import { getSiteNameForReports } from '@/lib/site-name';
import { __, sprintf } from '@/lib/i18n';

const TD = 'llmagnet-llm-txt-generator';

export type ReportPdfKind = 'bot-analytics' | 'pages' | 'products';

interface ReportPdfDownloadButtonProps {
  reportKind: ReportPdfKind;
  /** Short label for email subject / filename */
  reportLabel: string;
  buildPdf: () => Promise<jsPDF>;
  disabled?: boolean;
  className?: string;
}

function slugDate(): string {
  const d = new Date();
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}_${p(d.getHours())}${p(d.getMinutes())}`;
}

/* ─── Minimal self-contained toast ─────────────────────────────────────── */

type ToastKind = 'success' | 'error';

interface ToastState {
  message: string;
  kind: ToastKind;
  id: number;
}

function BottomToast({ toast, onDone }: { toast: ToastState; onDone: () => void }) {
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    timerRef.current = setTimeout(onDone, 5000);
    return () => {
      if (timerRef.current) clearTimeout(timerRef.current);
    };
  }, [toast.id, onDone]);

  const isError = toast.kind === 'error';

  return (
    <div
      role="status"
      aria-live="polite"
      className={[
        'fixed bottom-6 left-1/2 z-[9999] flex -translate-x-1/2 items-start gap-3',
        'max-w-sm w-full rounded-xl border px-4 py-3 shadow-xl',
        'animate-in fade-in slide-in-from-bottom-4 duration-300',
        isError
          ? 'border-red-200 bg-red-50 text-red-800'
          : 'border-emerald-200 bg-emerald-50 text-emerald-800',
      ].join(' ')}
    >
      {isError ? (
        <XCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-500" />
      ) : (
        <CheckCircle className="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
      )}
      <span className="text-sm leading-snug">{toast.message}</span>
      <Button
        type="button"
        aria-label={__('Dismiss', TD)}
        variant="ghost"
        size="icon-sm"
        onClick={onDone}
        className="ml-auto shrink-0 opacity-50 hover:opacity-100"
      >
        ×
      </Button>
    </div>
  );
}

/* ─── Main component ────────────────────────────────────────────────────── */

export function ReportPdfDownloadButton({
  reportKind,
  reportLabel,
  buildPdf,
  disabled = false,
  className = '',
}: ReportPdfDownloadButtonProps) {
  const [busy, setBusy] = useState(false);
  const [toast, setToast] = useState<ToastState | null>(null);
  const toastIdRef = useRef(0);

  const showToast = (message: string, kind: ToastKind) => {
    toastIdRef.current += 1;
    setToast({ message, kind, id: toastIdRef.current });
  };

  const run = async () => {
    setBusy(true);
    try {
      const doc = await buildPdf();
      const blob = doc.output('blob');
      const fname = `llmagnet-${reportKind}-${slugDate()}.pdf`;

      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = fname;
      a.setAttribute('download', fname);
      a.rel = 'noopener';
      // Dispatch on a detached anchor: the click never propagates to document-level
      // listeners (e.g. the WP admin nav-transition script), so nothing can hijack
      // the page while the browser handles the download.
      a.dispatchEvent(new MouseEvent('click', { bubbles: false, cancelable: true }));
      window.setTimeout(() => URL.revokeObjectURL(url), 2_000);

      const root = (window as any).wpApiSettings?.root as string | undefined;
      const nonce = (window as any).wpApiSettings?.nonce as string | undefined;
      if (!root || !nonce) {
        showToast(__('PDF downloaded. Email could not be sent (API settings missing).', TD), 'error');
        return;
      }

      const buf = await blob.arrayBuffer();
      const pdfBase64 = arrayBufferToBase64(buf);
      const siteName = getSiteNameForReports();

      const res = await fetch(`${root}llm-analytics/v1/pdf-report-email`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce,
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          filename: fname,
          pdf_base64: pdfBase64,
          report_type: reportLabel,
          site_name: siteName,
        }),
      });

      const json = await res.json().catch(() => ({})) as { message?: string; download_url?: string };
      if (!res.ok) {
        const err = json.message || res.statusText;
        showToast(sprintf(__('Downloaded PDF. Email failed: %s', TD), err), 'error');
        return;
      }
      const extra = json.download_url ? __(' Link also in your email.', TD) : '';
      showToast(`${__('PDF downloaded and emailed to you.', TD)}${extra}`, 'success');
    } catch (e) {
      showToast((e as Error).message || __('Could not generate PDF.', TD), 'error');
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <div className={`flex flex-col items-end gap-1 ${className}`}>
        <Button
          type="button"
          onClick={run}
          disabled={disabled || busy}
          variant="default"
          size="default"
        >
          {busy ? (
            <Loader2 className="h-4 w-4 animate-spin" />
          ) : (
            <Download className="h-4 w-4" />
          )}
          {__('Download PDF', TD)}
          <Mail className="h-3.5 w-3.5 opacity-90" aria-hidden />
        </Button>
      </div>

      {toast && (
        <BottomToast toast={toast} onDone={() => setToast(null)} />
      )}
    </>
  );
}
