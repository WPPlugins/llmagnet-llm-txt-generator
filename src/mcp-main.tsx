/**
 * MCP & AI page entry (mcp-ai-spec Workstream D, Phase E Lane E2).
 *
 * Loaded lazily by admin-shell-main.tsx for the `llmagnet-ai-seo-mcp`
 * submenu page (shell wiring in docs/handoffs/e2-shell-snippet.md).
 */
import { McpPage } from './components/mcp/mcp-page';
import { initEntry } from './hooks/use-bootstrap';
import './index.css';

initEntry('llmagnetMcpData', 'MCP & AI');

export function McpApp() {
  return (
    <div
      className="llms-mcp-react-app"
      style={{ position: 'relative', backgroundColor: '#F0F0F1', minHeight: '100%' }}
    >
      <McpPage />
    </div>
  );
}
