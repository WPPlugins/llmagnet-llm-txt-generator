/**
 * Connections admin page (GA4 + Search Console).
 *
 * Loaded lazily by admin-shell-main.tsx for `llmagnet-ai-seo-connections`.
 */
import { ConnectionsPage } from './components/connections/connections-page';
import { initEntry } from './hooks/use-bootstrap';
import './index.css';

initEntry('llmagnetConnectionsData', 'Connections');

export function ConnectionsApp() {
  return (
    <div
      className="llms-connections-react-app"
      style={{ position: 'relative', backgroundColor: '#F0F0F1', minHeight: '100%' }}
    >
      <div className="wrap p-4 sm:p-6">
        <ConnectionsPage />
      </div>
    </div>
  );
}
