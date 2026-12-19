import {
  LayoutDashboard,
  FileText,
  Sparkles,
  BarChart2,
  FileCode,
  Radar,
  Plug,
  Link2,
  ChevronLeft,
  ChevronRight,
  Bug,
  Circle,
  Info,
  type LucideIcon,
} from 'lucide-react';
import { memo, useState } from 'react';
import { trackFeedbackOpened, trackSidebarNavClicked } from '../lib/mixpanel';
import { useNavNewBadge } from '../lib/nav-new-badge';
import { FeedbackModal } from './feedback-modal';
import { __ } from '../lib/i18n';

interface NavItem {
  id: string;
  slug: string;
  label: string;
  icon: LucideIcon;
}

const TD = 'llmagnet-llm-txt-generator';

const ICON_BY_SLUG: Record<string, LucideIcon> = {
  'llmagnet-ai-seo-optimizer': LayoutDashboard,
  'llmagnet-ai-seo-overview': LayoutDashboard,
  'llmagnet-ai-seo-pages': FileText,
  'llmagnet-ai-seo-bot-analytics': Sparkles,
  'llmagnet-ai-seo-connections': Link2,
  'llmagnet-ai-seo-reports': BarChart2,
  'llmagnet-ai-seo-content-settings': FileCode,
  'llmagnet-ai-seo-agent-ready': Radar,
  'llmagnet-ai-seo-mcp': Plug,
  'llmagnet-ai-seo-system-information': Info,
};

function fallbackNavItems(): NavItem[] {
  return [
    { id: 'overview', slug: 'llmagnet-ai-seo-optimizer', label: __('Overview', TD), icon: LayoutDashboard },
    { id: 'pages', slug: 'llmagnet-ai-seo-pages', label: __('Pages', TD), icon: FileText },
    { id: 'bot-analytics', slug: 'llmagnet-ai-seo-bot-analytics', label: __('Bot Analytics', TD), icon: Sparkles },
    { id: 'connections', slug: 'llmagnet-ai-seo-connections', label: __('GA4 & Search Console', TD), icon: Link2 },
    { id: 'llms-txt', slug: 'llmagnet-ai-seo-content-settings', label: __('LLMs.txt', TD), icon: FileCode },
    { id: 'agent-ready', slug: 'llmagnet-ai-seo-agent-ready', label: __('Agent Ready', TD), icon: Radar },
    { id: 'mcp', slug: 'llmagnet-ai-seo-mcp', label: __('MCP & AI', TD), icon: Plug },
  ];
}

function isAdminNavItem(value: unknown): value is { id: string; label: string; slug: string } {
  if (!value || typeof value !== 'object') return false;
  const item = value as Record<string, unknown>;
  return (
    typeof item.id === 'string' && item.id.trim() !== '' &&
    typeof item.label === 'string' && item.label.trim() !== '' &&
    typeof item.slug === 'string' && item.slug.trim() !== ''
  );
}

function readNavItems(): NavItem[] {
  const raw = window.llmagnetAdminNav;
  if (Array.isArray(raw) && raw.length > 0 && raw.every(isAdminNavItem)) {
    return raw.map((item) => ({
      id: item.id,
      slug: item.slug,
      label: item.label,
      icon: ICON_BY_SLUG[item.slug] ?? Circle,
    }));
  }
  return fallbackNavItems();
}

interface NavSidebarProps {
  currentPage: string;
  onNavigate: (slug: string) => void;
  collapsed: boolean;
  onToggle: () => void;
}

const NavSidebarRow = memo(function NavSidebarRow({
  item,
  currentPage,
  collapsed,
  slugToLabel,
  onNavigate,
}: {
  item: NavItem;
  currentPage: string;
  collapsed: boolean;
  slugToLabel: Record<string, string>;
  onNavigate: (slug: string) => void;
}) {
  const Icon = item.icon;
  const isActive = currentPage === item.slug;
  const showNewBadge = useNavNewBadge(item.slug, currentPage);

  return (
    <button
      type="button"
      onClick={() => {
        trackSidebarNavClicked(
          item.label,
          slugToLabel[currentPage] ?? currentPage,
          collapsed ? 'collapsed' : 'expanded',
        );
        onNavigate(item.slug);
      }}
      title={collapsed ? item.label : undefined}
      aria-label={item.label}
      aria-current={isActive ? 'page' : undefined}
      style={{
        display: 'flex',
        alignItems: 'center',
        gap: 10,
        width: '100%',
        padding: collapsed ? '10px 0' : '9px 14px',
        justifyContent: collapsed ? 'center' : 'flex-start',
        background: isActive ? '#F6E9F4' : 'transparent',
        color: isActive ? '#1B0C27' : '#374151',
        border: 'none',
        borderLeft: isActive ? '3px solid #1B0C27' : '3px solid transparent',
        cursor: 'pointer',
        fontSize: 13,
        fontWeight: isActive ? 600 : 400,
        fontFamily: 'inherit',
        transition: 'background 150ms ease, color 150ms ease',
        whiteSpace: 'nowrap',
        overflow: 'hidden',
        textAlign: 'left',
        lineHeight: 1.4,
      }}
    >
      <Icon
        className={`flex-shrink-0 ${isActive ? '#1B0C27' : 'text-gray-500'}`}
        strokeWidth={isActive ? 2 : 1.75}
        style={{ width: 18, height: 18 }}
      />
      {!collapsed && (
        <span
          style={{
            flex: 1,
            minWidth: 0,
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'space-between',
            gap: 8,
          }}
        >
          <span style={{ overflow: 'hidden', textOverflow: 'ellipsis' }}>{item.label}</span>
          {showNewBadge && (
            <span
              aria-hidden
              style={{
                flexShrink: 0,
                fontSize: 10,
                fontWeight: 700,
                letterSpacing: '0.04em',
                lineHeight: 1,
                padding: '3px 6px',
                borderRadius: 4,
                background: '#EDE9FE',
                color: '#5B21B6',
              }}
            >
              NEW
            </span>
          )}
        </span>
      )}
    </button>
  );
});

export const NavSidebar = memo(function NavSidebar({ currentPage, onNavigate, collapsed, onToggle }: NavSidebarProps) {
  const [feedbackOpen, setFeedbackOpen] = useState(false);
  const navItems = readNavItems();
  const slugToLabel = Object.fromEntries(navItems.map((item) => [item.slug, item.label]));

  return (
    <aside
      style={{
        width: collapsed ? 56 : 220,
        flexShrink: 0,
        alignSelf: 'stretch',
        height: '100%',
        minHeight: 0,
        transition: 'width 250ms ease',
        background: '#fff',
        borderRight: '1px solid #e5e7eb',
        display: 'flex',
        flexDirection: 'column',
        overflow: 'hidden',
        boxSizing: 'border-box',
      }}
    >
      {/* Collapse / expand toggle */}
      <div
        style={{
          display: 'flex',
          justifyContent: collapsed ? 'center' : 'flex-end',
          padding: '10px 8px',
          borderBottom: '1px solid #f3f4f6',
        }}
      >
        <button
          type="button"
          onClick={onToggle}
          title={collapsed ? __('Expand menu', 'llmagnet-llm-txt-generator') : __('Collapse menu', 'llmagnet-llm-txt-generator')}
          aria-label={collapsed ? __('Expand menu', 'llmagnet-llm-txt-generator') : __('Collapse menu', 'llmagnet-llm-txt-generator')}
          aria-expanded={!collapsed}
          style={{
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            width: 28,
            height: 28,
            borderRadius: 6,
            border: '1px solid #e5e7eb',
            background: '#f9fafb',
            cursor: 'pointer',
            color: '#6b7280',
            padding: 0,
          }}
        >
          {collapsed ? (
            <ChevronRight className="w-4 h-4" strokeWidth={2} aria-hidden="true" />
          ) : (
            <ChevronLeft className="w-4 h-4" strokeWidth={2} aria-hidden="true" />
          )}
        </button>
      </div>

      {/* Navigation + footer — footer stays pinned; nav only scrolls its items */}
      <div
        style={{
          flex: 1,
          minHeight: 0,
          display: 'flex',
          flexDirection: 'column',
          overflow: 'hidden',
        }}
      >
        <nav
          className="llms-nav-sidebar-scroll"
          style={{
            flex: '1 1 auto',
            minHeight: 0,
            padding: '6px 0',
            overflowY: 'auto',
            overscrollBehavior: 'contain',
            WebkitOverflowScrolling: 'touch',
          }}
        >
          {navItems.map((item) => (
            <NavSidebarRow
              key={item.id}
              item={item}
              currentPage={currentPage}
              collapsed={collapsed}
              slugToLabel={slugToLabel}
              onNavigate={onNavigate}
            />
          ))}
        </nav>

        <footer
          style={{
            borderTop: '1px solid #e5e7eb',
            padding: '8px 0 10px',
            flexShrink: 0,
            background: '#fff',
          }}
        >
        <button
          type="button"
          onClick={() => {
            trackFeedbackOpened(
              slugToLabel[currentPage] ?? currentPage,
              collapsed ? 'collapsed' : 'expanded',
            );
            setFeedbackOpen(true);
          }}
          title={collapsed ? __('Feedback / bugs', 'llmagnet-llm-txt-generator') : undefined}
          aria-label={__('Feedback / bugs', 'llmagnet-llm-txt-generator')}
          style={{
            display: 'flex',
            alignItems: 'center',
            gap: 10,
            width: '100%',
            padding: collapsed ? '10px 0' : '9px 14px',
            justifyContent: collapsed ? 'center' : 'flex-start',
            background: 'transparent',
            color: '#374151',
            border: 'none',
            cursor: 'pointer',
            fontSize: 13,
            fontWeight: 400,
            fontFamily: 'inherit',
            lineHeight: 1.4,
          }}
        >
          <Bug
            className="flex-shrink-0 text-gray-500"
            strokeWidth={1.75}
            style={{ width: 18, height: 18 }}
          />
          {!collapsed && (
            <span style={{ overflow: 'hidden', textOverflow: 'ellipsis' }}>{__('Feedback / bugs', 'llmagnet-llm-txt-generator')}</span>
          )}
        </button>
        </footer>
      </div>

      <FeedbackModal open={feedbackOpen} onClose={() => setFeedbackOpen(false)} />
    </aside>
  );
});
