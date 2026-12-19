import { useState, useEffect } from 'react';
import { ScreenLoader } from './screen-loader';
import { readPageStatsResponse } from '@/lib/utils';
import { __ } from '@/lib/i18n';
import { defaultBotLogo, getBotLogos } from '@/lib/bot-logos';

interface WooCommerceData {
  active: boolean;
  version: string | null;
  product_count: number;
  currency: string;
  currency_symbol: string;
}

interface TopPagesProductsProps {
  apiRoot: string;
  apiNamespace: string;
  pluginUrl: string;
  woocommerce?: WooCommerceData;
}

export function TopPagesProducts({ 
  apiRoot, 
  apiNamespace, 
  pluginUrl, 
}: TopPagesProductsProps) {
  return (
    <div className="border border-gray-200 bg-white px-6 py-[18px] shadow-sm" style={{ position: 'relative', height: '100%' }}>
      <div className="mb-4 flex h-[28px] items-center justify-between">
        <div className="flex min-h-[28px] items-center gap-3">
          <h3 className="text-xl font-semibold text-gray-900">{__('Top Pages', 'llmagnet-llm-txt-generator')}</h3>
          <a
            href="/wp-admin/admin.php?page=llmagnet-ai-seo-pages"
            className="text-sm text-gray-600 hover:text-gray-800 font-medium underline"
          >
            {__('View all', 'llmagnet-llm-txt-generator')}
          </a>
        </div>
      </div>

      <div>
        <PagesOverviewContent
          apiRoot={apiRoot}
          apiNamespace={apiNamespace}
          pluginUrl={pluginUrl}
        />
      </div>
    </div>
  );
}

// Simplified version of PagesOverview without the card wrapper
function PagesOverviewContent({ 
  apiRoot, 
  apiNamespace 
}: {
  apiRoot: string;
  apiNamespace: string;
  pluginUrl: string;
}) {
  const [isLoading, setIsLoading] = useState(true);
  const [pageStats, setPageStats] = useState<any[]>([]);

  const botLogos = getBotLogos();
  const defaultLogo = defaultBotLogo();

  useEffect(() => {
    fetchPageStats();
  }, []);

  const fetchPageStats = async () => {
    try {
      setIsLoading(true);
      const response = await fetch(`${apiRoot}${apiNamespace}/page-stats`, {
        headers: { 'X-WP-Nonce': (window as any).wpApiSettings?.nonce || '' },
        credentials: 'same-origin',
      });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const data = await response.json();
      const statsArray = readPageStatsResponse<any>(data).pages.slice(0, 5);
      setPageStats(statsArray);
    } catch (err) {
      console.error('Error fetching page stats:', err);
      setPageStats([]);
    } finally {
      setIsLoading(false);
    }
  };

  const truncateText = (text: string, maxLength: number = 50) => {
    if (!text) return '';
    return text.length > maxLength ? text.substring(0, maxLength) + '...' : text;
  };

  if (isLoading) {
    return <ScreenLoader variant="section" />;
  }

  if (pageStats.length === 0) {
    return (
      <div className="py-8 text-center text-gray-500">
        <p className="text-sm">{__('No page traffic yet.', 'llmagnet-llm-txt-generator')}</p>
        <p className="text-xs mt-1">{__('Bot visits will appear here once crawlers access your pages.', 'llmagnet-llm-txt-generator')}</p>
      </div>
    );
  }

  return (
    <div style={{ position: 'relative', width: '100%', overflow: 'hidden' }}>
      <table className="w-full bg-white table-fixed" style={{ borderCollapse: 'collapse' }}>
        <thead>
          <tr>
            <th scope="col" className="py-2 px-4 text-left text-sm font-semibold text-gray-700" style={{ borderBottom: '1px solid #F2D7F2', width: '55%' }}>{__('Pages', 'llmagnet-llm-txt-generator')}</th>
            <th scope="col" className="py-2 pl-2 pr-4 text-right text-sm font-semibold text-gray-700" style={{ borderBottom: '1px solid #F2D7F2', width: '15%' }}>{__('Visits', 'llmagnet-llm-txt-generator')}</th>
            <th scope="col" className="py-2 pl-4 pr-4 text-right text-sm font-semibold text-gray-700" style={{ borderBottom: '1px solid #F2D7F2', width: '30%' }}>{__('Models', 'llmagnet-llm-txt-generator')}</th>
          </tr>
        </thead>
        <tbody>
          {pageStats.map((page, index) => (
            <tr key={`${page.page_path}-${index}`} className="hover:bg-gray-50">
              <td className="py-2 px-4 text-sm text-gray-800" style={{ borderBottom: '1px solid #F2D7F2', maxWidth: 0 }}>
                <div style={{ overflow: 'hidden' }}>
                  <div className="font-medium text-gray-900 truncate" title={page.page_title}>
                    {truncateText(page.page_title, 50)}
                  </div>
                  <div className="text-xs text-gray-500 truncate" title={page.page_url}>
                    {page.page_path === '/' ? (
                      <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-600">
                        {__('Site Homepage', 'llmagnet-llm-txt-generator')}
                      </span>
                    ) : truncateText(page.page_path, 50)}
                  </div>
                </div>
              </td>
              <td className="py-2 pl-2 pr-4 text-sm text-gray-800 text-right" style={{ borderBottom: '1px solid #F2D7F2' }}>
                {page.bot_visits.toLocaleString()}
              </td>
              <td className="py-2 pl-4 pr-4 text-sm text-gray-800 text-right" style={{ borderBottom: '1px solid #F2D7F2' }}>
                <div className="flex items-center justify-end">
                  {page.bots.slice(0, 4).map((botName: string, botIndex: number) => {
                    return (
                      <img
                        key={`${botName}-${botIndex}`}
                        src={botLogos[botName] || defaultLogo}
                        alt={botName}
                        className="h-6 w-6 rounded-full object-cover"
                        title={botName}
                        loading="lazy"
                        style={{ marginLeft: botIndex === 0 ? 0 : '-6px', zIndex: botIndex, border: '0.5px solid #e8e3de' }}
                        onError={(e) => {
                          const target = e.target as HTMLImageElement;
                          if (target.src !== defaultLogo) target.src = defaultLogo;
                        }}
                      />
                    );
                  })}
                  {page.bots.length > 4 && (
                    <div 
                      className="flex items-center justify-center h-6 w-6 rounded-full bg-gray-100 border-2 border-white text-xs font-medium text-gray-600"
                      style={{ marginLeft: '-6px', zIndex: 5 }}
                    >
                      +{page.bots.length - 4}
                    </div>
                  )}
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      
    </div>
  );
}
