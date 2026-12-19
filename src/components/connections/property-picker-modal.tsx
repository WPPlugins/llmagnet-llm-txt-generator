import { useEffect, useId, useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { listProperties, setProperty } from './api';
import type { ConnectionSource, PropertyOption } from './types';
import { formatPropertyLabel } from './format-property-label';
import { trackConnectionsConnected, trackConnectionsPropertySelected } from './tracking';
import { __ } from '../../lib/i18n';

interface PropertyPickerModalProps {
  source: ConnectionSource;
  open: boolean;
  onClose: () => void;
  onSaved: () => void;
}

const SELECT_CLASS =
  'mt-1.5 w-full px-3 py-2 border border-gray-300 rounded-md text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500';

export function PropertyPickerModal({ source, open, onClose, onSaved }: PropertyPickerModalProps) {
  const selectId = useId();
  const searchId = useId();
  const [items, setItems] = useState<PropertyOption[]>([]);
  const [selected, setSelected] = useState<string>('');
  const [query, setQuery] = useState('');
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const filteredItems = useMemo(() => {
    const needle = query.trim().toLowerCase();
    if (!needle) {
      return items;
    }
    return items.filter((item) => {
      const label = formatPropertyLabel(item.name).toLowerCase();
      return item.name.toLowerCase().includes(needle) || label.includes(needle);
    });
  }, [items, query]);

  useEffect(() => {
    if (!open) {
      setQuery('');
      return;
    }
    let cancelled = false;
    (async () => {
      setLoading(true);
      setError(null);
      try {
        const res = await listProperties(source);
        if (!cancelled) {
          setItems(res.items);
          setSelected(res.items[0]?.id ?? '');
        }
      } catch (e) {
        if (!cancelled) {
          setError(e instanceof Error ? e.message : __('Could not load properties', 'llmagnet-llm-txt-generator'));
        }
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [open, source]);

  useEffect(() => {
    if (filteredItems.length === 0) {
      setSelected('');
      return;
    }
    if (!filteredItems.some((item) => item.id === selected)) {
      setSelected(filteredItems[0].id);
    }
  }, [filteredItems, selected]);

  if (!open) return null;

  const title =
    source === 'ga4'
      ? __('Choose GA4 property', 'llmagnet-llm-txt-generator')
      : __('Choose Search Console site', 'llmagnet-llm-txt-generator');

  const fieldLabel =
    source === 'ga4'
      ? __('GA4 property', 'llmagnet-llm-txt-generator')
      : __('Search Console site', 'llmagnet-llm-txt-generator');

  const handleSave = async () => {
    const item = items.find((i) => i.id === selected);
    if (!item) return;
    setSaving(true);
    setError(null);
    try {
      await setProperty(source, item.id, item.name);
      trackConnectionsPropertySelected(source);
      trackConnectionsConnected(source);
      onSaved();
      onClose();
    } catch (e) {
      setError(e instanceof Error ? e.message : __('Could not save property', 'llmagnet-llm-txt-generator'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-[100000] flex items-center justify-center p-4"
      style={{ background: 'rgba(0,0,0,0.45)' }}
      role="dialog"
      aria-modal="true"
      aria-labelledby="conn-property-title"
    >
      <div className="bg-white rounded-lg shadow-xl max-w-md w-full p-6">
        <h2 id="conn-property-title" className="text-lg font-semibold text-gray-900 m-0">
          {title}
        </h2>
        <p className="text-sm text-gray-500 mt-2 mb-4">
          {__(
            'Pick the property or site LLMagnet should read. You can change this later.',
            'llmagnet-llm-txt-generator',
          )}
        </p>

        {loading && <p className="text-sm text-gray-500">{__('Loading…', 'llmagnet-llm-txt-generator')}</p>}
        {error && <p className="text-sm text-red-600 mb-3">{error}</p>}

        {!loading && items.length > 0 && (
          <div className="mb-4 space-y-3">
            {items.length > 3 && (
              <div>
                <Label htmlFor={searchId} className="text-gray-700">
                  {__('Search properties', 'llmagnet-llm-txt-generator')}
                </Label>
                <Input
                  id={searchId}
                  type="search"
                  value={query}
                  onChange={(event) => setQuery(event.target.value)}
                  placeholder={__('Type to filter…', 'llmagnet-llm-txt-generator')}
                  className="mt-1.5"
                  autoComplete="off"
                  aria-controls={selectId}
                />
              </div>
            )}
            <div>
              <Label htmlFor={selectId} className="text-gray-700">
                {fieldLabel}
              </Label>
              {filteredItems.length === 0 ? (
                <p className="text-sm text-gray-500 mt-2" role="status">
                  {__('No matching properties', 'llmagnet-llm-txt-generator')}
                </p>
              ) : (
                <select
                  id={selectId}
                  value={selected}
                  onChange={(event) => setSelected(event.target.value)}
                  className={SELECT_CLASS}
                  disabled={saving}
                >
                  {filteredItems.map((item) => (
                    <option key={item.id} value={item.id}>
                      {formatPropertyLabel(item.name)}
                    </option>
                  ))}
                </select>
              )}
            </div>
          </div>
        )}

        <div className="flex justify-end gap-2">
          <Button type="button" variant="outline" onClick={onClose} disabled={saving}>
            {__('Cancel', 'llmagnet-llm-txt-generator')}
          </Button>
          <Button type="button" onClick={() => void handleSave()} disabled={saving || !selected}>
            {saving ? __('Saving…', 'llmagnet-llm-txt-generator') : __('Save', 'llmagnet-llm-txt-generator')}
          </Button>
        </div>
      </div>
    </div>
  );
}
