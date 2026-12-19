import { useState, useEffect } from 'react';
import { htmlToPlainText } from '@/utils/sanitize-html';
import { __, sprintf } from '@/lib/i18n';
import { defaultBotLogo, getBotLogos } from '@/lib/bot-logos';

interface ProductOfWeekData {
  product_id: number;
  product_name: string;
  product_url: string;
  thumbnail: string;
  price: string;
  formatted_price: string;
  impressions: number;
  bots: Array<{ bot_name: string; visits: number }>;
}

interface ProductOfWeekProps {
  apiRoot: string;
  apiNamespace: string;
}

const botLogos = new Proxy({} as Record<string, string>, {
  get(_t, name: string) {
    return getBotLogos()[name] || defaultBotLogo();
  },
});
const defaultLogo = defaultBotLogo();

export function ProductOfWeek({ apiRoot, apiNamespace }: ProductOfWeekProps) {
  const [isLoading, setIsLoading] = useState(true);
  const [product, setProduct] = useState<ProductOfWeekData | null>(null);
  const [hasData, setHasData] = useState(false);

  useEffect(() => {
    fetchProductOfWeek();
  }, []);

  const fetchProductOfWeek = async () => {
    try {
      setIsLoading(true);
      
      const response = await fetch(
        `${apiRoot}${apiNamespace}/product-of-week`,
        {
          headers: {
            'X-WP-Nonce': (window as any).wpApiSettings?.nonce || '',
          },
          credentials: 'same-origin',
        }
      );

      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }

      const data = await response.json();
      setProduct(data.product);
      setHasData(data.has_data);
    } catch (err) {
      console.error('Error fetching product of week:', err);
      setProduct(null);
      setHasData(false);
    } finally {
      setIsLoading(false);
    }
  };

  const displayProduct = product;
  const showData = hasData;

  return (
    <div className="bg-white border border-gray-200 shadow-sm p-6" style={{ position: 'relative' }}>
      <h3 className="mb-4 text-lg font-semibold text-gray-900">{__('Product of the Week', 'llmagnet-llm-txt-generator')}</h3>

      {isLoading ? (
        <div className="py-8 text-center text-gray-500">
          <div className="animate-pulse space-y-3">
            <div className="w-20 h-20 bg-gray-200 rounded-lg mx-auto"></div>
            <div className="h-4 bg-gray-200 rounded w-3/4 mx-auto"></div>
            <div className="h-4 bg-gray-200 rounded w-1/2 mx-auto"></div>
          </div>
        </div>
      ) : !showData || !displayProduct ? (
        <div className="py-6 text-center text-gray-500">
          <svg xmlns="http://www.w3.org/2000/svg" className="h-10 w-10 mx-auto text-gray-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
          </svg>
          <p className="text-sm font-medium">{__('No Products Viewed', 'llmagnet-llm-txt-generator')}</p>
          <p className="text-xs mt-1">{__('No products were viewed by bots in the last week.', 'llmagnet-llm-txt-generator')}</p>
        </div>
      ) : (
        <div className="space-y-4">
          {/* Product Image - Centered and Larger */}
          <div className="flex justify-center">
            {displayProduct.thumbnail ? (
              <img 
                src={displayProduct.thumbnail} 
                alt={displayProduct.product_name}
                className="w-20 h-20 object-cover rounded-lg"
                onError={(e) => {
                  (e.target as HTMLImageElement).style.display = 'none';
                }}
              />
            ) : (
              <div className="w-20 h-20 bg-gray-100 rounded-lg flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" className="h-10 w-10 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
              </div>
            )}
          </div>
          
          {/* Product Name - Centered */}
          <div className="text-center">
            <a 
              href={displayProduct.product_url}
              target="_blank"
              rel="noopener noreferrer"
              className="font-semibold text-gray-900 hover:text-purple-600 transition-colors text-base"
              title={displayProduct.product_name}
            >
              {displayProduct.product_name}
            </a>
            {/* Price if available */}
            {displayProduct.formatted_price && (
              <p className="text-sm text-gray-500 mt-1">{htmlToPlainText(displayProduct.formatted_price)}</p>
            )}
          </div>

          {/* Stats Row */}
          <div className="flex items-center justify-between pt-3 border-t border-gray-100">
            <div>
              <span className="text-sm text-gray-500">{__('Bot Views', 'llmagnet-llm-txt-generator')}</span>
              <p className="text-xl font-bold text-gray-900">{displayProduct.impressions.toLocaleString()}</p>
            </div>
            
            {/* Bot Logos */}
            <div className="flex items-center gap-1">
              {displayProduct.bots.slice(0, 4).map((bot, index) => (
                <img
                  key={`${bot.bot_name}-${index}`}
                  src={botLogos[bot.bot_name] || defaultLogo}
                  alt={bot.bot_name}
                  className="h-6 w-6 rounded-full object-cover"
                  title={sprintf(__('%1$s: %2$d visits', 'llmagnet-llm-txt-generator'), bot.bot_name, bot.visits)}
                  style={{ border: '1px solid #e5e7eb' }}
                  onError={(e) => {
                    const target = e.target as HTMLImageElement;
                    if (target.src !== defaultLogo) {
                      target.src = defaultLogo;
                    }
                  }}
                />
              ))}
              {displayProduct.bots.length > 4 && (
                <span className="text-xs text-gray-500 ml-1">
                  +{displayProduct.bots.length - 4}
                </span>
              )}
            </div>
          </div>
        </div>
      )}
      
    </div>
  );
}
