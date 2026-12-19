import React, { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { DashboardAnalytics } from './dashboard-analytics';
import { TopPagesProducts } from './top-pages-products';
import { __, sprintf, _n } from '../lib/i18n';

interface DashboardData {
  rootPath: string;
  lastGenerated: string | null;
  llmsTxtExists: boolean;
  llmsTxtUrl: string;
  llmsTxtSize?: string;
  postsCount: number;
  markdownCount: number;
  itemsInLlms: number;
  totalAllPostTypes: number;
  botVisits30Days: number;
  botClicks30Days: number;
  imageCount: number;
  imagesWithoutAlt: Array<{
    id: number;
    url: string;
    type: string;
    post_id: number;
    post_title: string;
    preview_url: string;
  }>;
  postTypeBreakdown?: Array<{
    name: string;
    label: string;
    total: number;
    selected: number;
    in_llms?: number;
  }>;
  settings: {
    post_types: string[];
    full_content: boolean;
    days_to_include: number;
    delete_on_uninstall: boolean;
    include_images?: boolean;
    llm_response_images?: Array<{
      id: number;
      position: 'before' | 'after';
    }>;
    // Keep old fields for backward compatibility
    llm_response_image_id?: number;
    llm_response_image_position?: 'before' | 'after';
  };
  postTypes: Array<{
    name: string;
    label: string;
  }>;
  imageData?: {
    id: number;
    url: string;
    preview_url: string;
    width?: number;
    height?: number;
  } | null;
  pluginVersion: string;
  wordpressVersion: string;
  woocommerce?: {
    active: boolean;
    version: string | null;
    product_count: number;
    currency: string;
    currency_symbol: string;
  };
  llmsFullInfo?: {
    exists: boolean;
    size: number;
    size_formatted: string;
    post_count: number;
    warning: number | null;
  };
}

interface DashboardProps {
  data: DashboardData;
  onGenerateNow: () => Promise<{ success: boolean; message: string; timestamp?: string }>;
}

export function Dashboard({ data, onGenerateNow }: DashboardProps) {
  // Log all dashboard data to console for debugging
  console.log('Dashboard Data:', {
    rootPath: data.rootPath,
    lastGenerated: data.lastGenerated,
    llmsTxtExists: data.llmsTxtExists,
    llmsTxtUrl: data.llmsTxtUrl,
    llmsTxtSize: data.llmsTxtSize,
    postsCount: data.postsCount,
    markdownCount: data.markdownCount,
    settings: data.settings,
    postTypes: data.postTypes,
    imageData: data.imageData,
    pluginVersion: data.pluginVersion,
    wordpressVersion: data.wordpressVersion
  });
  
  const [isGenerating, setIsGenerating] = useState(false);
  const [generateMessage, setGenerateMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);
  const [dropdownOpen, setDropdownOpen] = useState(false);
  const dropdownRef = React.useRef<HTMLDivElement | null>(null);
  
  // Alt text modal state
  const [isAltTextModalOpen, setIsAltTextModalOpen] = useState(false);
  const [imagesWithoutAlt, setImagesWithoutAlt] = useState<typeof data.imagesWithoutAlt>(data.imagesWithoutAlt || []);
  const [imageAltTexts, setImageAltTexts] = useState<Record<number, string>>({});
  const [isUpdatingAltText, setIsUpdatingAltText] = useState(false);
  
  // Calculate AI availability score (percentage of site covered in llms.txt)
  const calculateAIAvailabilityScore = () => {
    if (data.totalAllPostTypes === 0) return 0;
    // Calculate: (items actually in llms.txt / total of all post types) * 100
    return Math.round((data.itemsInLlms / Math.max(data.totalAllPostTypes, 1)) * 100);
  };
  
  // Initialize alt text fields when modal opens or images change
  React.useEffect(() => {
    if (isAltTextModalOpen && imagesWithoutAlt.length > 0) {
      console.log('Initializing alt text fields for', imagesWithoutAlt.length, 'images');
      const initialAltTexts: Record<number, string> = {};
      
      imagesWithoutAlt.forEach(image => {
        if (image.id > 0) {
          // Generate a default alt text based on post title
          initialAltTexts[image.id] = `Image from ${image.post_title}`;
        }
      });
      
      // Only set if we have values to avoid overwriting user input
      if (Object.keys(initialAltTexts).length > 0) {
        console.log('Setting initial alt texts:', initialAltTexts);
        setImageAltTexts(initialAltTexts);
      }
    }
  }, [isAltTextModalOpen, imagesWithoutAlt]);
  
  // Close dropdown when clicking outside
  React.useEffect(() => {
    function handleClickOutside(event: MouseEvent) {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target as Node)) {
        setDropdownOpen(false);
      }
    }
    
    document.addEventListener('mousedown', handleClickOutside);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
    };
  }, []);

  const handleGenerateNow = async () => {
    setIsGenerating(true);
    setGenerateMessage(null);
    
    try {
      const result = await onGenerateNow();
      setGenerateMessage({
        type: result.success ? 'success' : 'error',
        text: result.message
      });
      
      // Clear message after 5 seconds
      setTimeout(() => setGenerateMessage(null), 5000);
    } catch (error) {
      setGenerateMessage({
        type: 'error',
        text: __('An error occurred while generating files.', 'llmagnet-llm-txt-generator')
      });
    } finally {
      setIsGenerating(false);
    }
  };


  
  // State for global success message
  const [globalSuccessMessage, setGlobalSuccessMessage] = useState('');
  
  const aiAvailabilityScore = calculateAIAvailabilityScore();

  return (
    <div className="space-y-6">
      {/* Global success message */}
      {globalSuccessMessage && (
        <div className="bg-green-50 border border-green-200 text-green-700 p-4 rounded-md mb-4 flex items-center justify-between">
          <div className="flex items-center">
            <svg xmlns="http://www.w3.org/2000/svg" className="h-5 w-5 mr-2" viewBox="0 0 20 20" fill="currentColor">
              <path fillRule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clipRule="evenodd" />
            </svg>
            <span>{globalSuccessMessage}</span>
          </div>
          <button 
            onClick={() => setGlobalSuccessMessage('')}
            className="text-green-700 hover:text-green-800"
          >
            <svg xmlns="http://www.w3.org/2000/svg" className="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
              <path fillRule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clipRule="evenodd" />
            </svg>
          </button>
        </div>
      )}
      
      {/* Header */}
      <div className="mb-6">
        <div className="mb-4">
          <div className="flex items-center justify-between mb-2">
            <div className="flex items-center gap-3">
              <h1 className="text-2xl font-semibold text-gray-900">{__('LLMagnet Dashboard', 'llmagnet-llm-txt-generator')}</h1>
            </div>
            
            {/* Generate Button with Dropdown */}
            <div className="relative" ref={dropdownRef}>
              <div className="flex items-center gap-1">
                <Button 
                  onClick={handleGenerateNow}
                  disabled={isGenerating}
                  variant="default"
                  className="whitespace-nowrap px-4 py-2 text-sm font-medium rounded-r-none"
                >
                  {isGenerating ? __('Generating...', 'llmagnet-llm-txt-generator') : __('Generate Now', 'llmagnet-llm-txt-generator')}
                </Button>
                
                <Button
                  onClick={() => setDropdownOpen(!dropdownOpen)}
                  disabled={isGenerating}
                  variant="default"
                  className="px-2 py-2 rounded-l-none border-l border-white/20"
                >
                  <svg 
                    xmlns="http://www.w3.org/2000/svg" 
                    width="16" 
                    height="16" 
                    viewBox="0 0 24 24" 
                    fill="none" 
                    stroke="currentColor" 
                    strokeWidth="2" 
                    strokeLinecap="round" 
                    strokeLinejoin="round"
                  >
                    <polyline points="6 9 12 15 18 9"></polyline>
                  </svg>
                </Button>
              </div>
              
              {/* Dropdown Menu */}
              {dropdownOpen && (
                <div className="absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg z-10 border border-gray-200">
                  <div className="py-1">
                    {data.llmsTxtExists && (
                      <a 
                        href={data.llmsTxtUrl} 
                        target="_blank" 
                        rel="noopener noreferrer"
                        className="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                        onClick={() => setDropdownOpen(false)}
                      >
                        <svg 
                          xmlns="http://www.w3.org/2000/svg" 
                          className="h-4 w-4 mr-2" 
                          viewBox="0 0 24 24" 
                          fill="none" 
                          stroke="currentColor" 
                          strokeWidth="2" 
                          strokeLinecap="round" 
                          strokeLinejoin="round"
                        >
                          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                          <polyline points="14 2 14 8 20 8"></polyline>
                          <line x1="16" y1="13" x2="8" y2="13"></line>
                          <line x1="16" y1="17" x2="8" y2="17"></line>
                          <polyline points="10 9 9 9 8 9"></polyline>
                        </svg>
                        {__('View LLMS.txt', 'llmagnet-llm-txt-generator')}
                      </a>
                    )}
                  </div>
                </div>
              )}
            </div>
          </div>
          <p className="text-gray-600">{__('Manage your LLMS.txt file and LLM response settings', 'llmagnet-llm-txt-generator')}</p>
        </div>
      </div>

      {/* Status Overview - New AI Metrics */}
      <div className="bg-white border border-gray-200 shadow-sm p-6 rounded-md">
        <h3 className="text-lg font-medium mb-4">{__('Overview Statistics', 'llmagnet-llm-txt-generator')}</h3>
        
        <div className="flex flex-wrap gap-4">
          {/* AI Availability Score Card */}
          <div className="flex items-center bg-gradient-to-br from-blue-50 to-blue-100 rounded-lg px-4 py-3 min-w-0 flex-1 min-w-[160px] border border-blue-200">
            <div className="flex-1">
              <div className="text-sm font-medium text-gray-600 mb-1 flex items-center group relative">
                {__('AI Availability Score', 'llmagnet-llm-txt-generator')}
                <div className="ml-2 cursor-help relative">
                  <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4 text-gray-500 hover:text-gray-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                    <circle cx="12" cy="12" r="10" />
                    <path d="M12 16v-4" />
                    <path d="M12 8h.01" />
                  </svg>
                  
                  {/* Tooltip */}
                  <div className="absolute bottom-full left-0 mb-2 w-96 bg-white text-gray-900 text-xs rounded-lg shadow-xl border border-gray-200 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300 p-4 z-50">
                    <p className="font-semibold mb-2 text-gray-800">{__('Coverage Calculation', 'llmagnet-llm-txt-generator')}</p>
                    <p className="mb-3 text-gray-600 text-xs">{__('Formula: (Items in LLMS.txt ÷ Total Items) × 100', 'llmagnet-llm-txt-generator')}</p>
                    
                    {data.postTypeBreakdown && data.postTypeBreakdown.length > 0 ? (
                      <>
                        <p className="font-semibold mb-2 text-blue-700 text-xs uppercase tracking-wide">{__('Breakdown by Post Type:', 'llmagnet-llm-txt-generator')}</p>
                        <div className="space-y-1.5 mb-3 max-h-40 overflow-y-auto">
                          {data.postTypeBreakdown.map((pt) => (
                            <div key={pt.name} className="flex justify-between text-xs bg-gray-50 px-3 py-2 rounded border border-gray-200">
                              <span className="font-medium text-gray-700">{pt.label}:</span>
                              <span className="ml-2 flex items-center">
                                <span className="text-green-600 font-semibold">{pt.in_llms || 0}</span>
                                <span className="text-gray-400 mx-1">/</span>
                                <span className="text-gray-500">{pt.total}</span>
                                {pt.total > (pt.in_llms || 0) && (
                                  <span className="text-red-600 font-medium ml-2">({sprintf(__('%d missing', 'llmagnet-llm-txt-generator'), pt.total - (pt.in_llms || 0))})</span>
                                )}
                              </span>
                            </div>
                          ))}
                        </div>
                        <div className="border-t border-gray-300 pt-3 mt-3">
                          <div className="flex justify-between font-semibold text-sm">
                            <span className="text-gray-800">{__('Total:', 'llmagnet-llm-txt-generator')}</span>
                            <span className="flex items-center">
                              <span className="text-green-600">{data.itemsInLlms}</span>
                              <span className="text-gray-400 mx-1">/</span>
                              <span className="text-gray-600">{data.totalAllPostTypes}</span>
                              {data.totalAllPostTypes > data.itemsInLlms && (
                                <span className="text-red-600 font-semibold ml-2">({sprintf(__('%d missing', 'llmagnet-llm-txt-generator'), data.totalAllPostTypes - data.itemsInLlms)})</span>
                              )}
                            </span>
                          </div>
                        </div>
                      </>
                    ) : (
                      <p className="text-gray-600">
                        {sprintf(__('%1$d items included out of %2$d total items', 'llmagnet-llm-txt-generator'), data.itemsInLlms, data.totalAllPostTypes)}
                      </p>
                    )}
                  </div>
                </div>
              </div>
              <div className="text-sm text-gray-500">{__('Site coverage in llms.txt', 'llmagnet-llm-txt-generator')}</div>
            </div>
            <div className="ml-4 w-16 h-16 flex items-center justify-center">
              <svg className="w-16 h-16" viewBox="0 0 100 100">
                <circle cx="50" cy="50" r="45" fill="none" stroke="#e5e7eb" strokeWidth="8" />
                <circle 
                  cx="50" 
                  cy="50" 
                  r="45" 
                  fill="none" 
                  stroke={aiAvailabilityScore >= 75 ? '#16a34a' : aiAvailabilityScore >= 50 ? '#eab308' : '#ea580c'}
                  strokeWidth="8" 
                  strokeDasharray={`${(aiAvailabilityScore / 100) * 282.7} 282.7`}
                  strokeLinecap="round"
                  style={{ transform: 'rotate(-90deg)', transformOrigin: '50% 50%' }}
                />
                <text 
                  x="50" 
                  y="50" 
                  textAnchor="middle" 
                  dominantBaseline="central" 
                  fontSize="24" 
                  fontWeight="bold" 
                  fill={aiAvailabilityScore >= 75 ? '#16a34a' : aiAvailabilityScore >= 50 ? '#eab308' : '#ea580c'}
                >
                  {aiAvailabilityScore}%
                </text>
              </svg>
            </div>
          </div>
          
          {/* Bot Visits Last 30 Days Card */}
          <div className="flex items-center bg-gradient-to-br from-purple-50 to-purple-100 rounded-lg px-4 py-3 min-w-0 flex-1 min-w-[160px] border border-purple-200">
            <div className="flex-1">
              <div className="text-sm font-medium text-gray-600 mb-1">{__('Bot Visits (30 Days)', 'llmagnet-llm-txt-generator')}</div>
              <div className="text-lg font-bold text-purple-600 mb-1">{data.botVisits30Days.toLocaleString()}</div>
              <div className="text-sm text-gray-500">{__('Crawler activity', 'llmagnet-llm-txt-generator')}</div>
            </div>
          </div>
          
          {/* Clicks Card - Not Ready Yet */}
          <div className="flex items-center bg-gradient-to-br from-orange-50 to-orange-100 rounded-lg px-4 py-3 min-w-0 flex-1 min-w-[160px] border border-orange-200">
            <div className="flex-1">
              <div className="text-sm font-medium text-gray-600 mb-1">{__('Clicks (30 Days)', 'llmagnet-llm-txt-generator')}</div>
              <div className="text-lg font-bold text-orange-600 mb-1">{data.botClicks30Days.toLocaleString()}</div>
              <div className="text-sm text-gray-500">{__('Bot UTM clicks', 'llmagnet-llm-txt-generator')}</div>
            </div>
          </div>
        </div>
      </div>

      {/* Generate Message Section */}
      {generateMessage && (
        <div className="mb-4">
          <div className={`px-4 py-3 rounded-md text-sm ${
            generateMessage.type === 'success' 
              ? 'bg-green-50 text-green-800 border border-green-200'
              : 'bg-red-50 text-red-800 border border-red-200'
          }`}>
            {generateMessage.text}
          </div>
        </div>
      )}

      {/* Analytics Summary */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        {/* Bot Analytics */}
        <div className="bg-white border border-gray-200 shadow-sm p-6 rounded-md">
          <DashboardAnalytics 
            pluginUrl={(window as any).llmagnetDashboardData?.pluginUrl || ''}
            apiRoot={(window as any).wpApiSettings?.root || ''}
            apiNamespace="llm-analytics/v1"
            filterBots={['ChatGPT', 'Claude', 'Perplexity', 'Gemini', 'Grok']}
            showFullStatsLink={true}
          />
        </div>
        
        {/* Pages Analytics Overview */}
        <TopPagesProducts 
          apiRoot={(window as any).wpApiSettings?.root || ''}
          apiNamespace="llm-analytics/v1"
          pluginUrl={(window as any).llmagnetDashboardData?.pluginUrl || ''}
        />
      </div>

      {/* Content Settings & System Information moved to separate pages */}
      
      {/* Alt Text Modal */}
      {isAltTextModalOpen && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
          <div className="bg-white rounded-lg shadow-xl max-w-3xl w-full max-h-[90vh] overflow-y-auto">
            <div className="p-6">
              <div className="flex justify-between items-center mb-4">
                <h2 className="text-xl font-semibold">{__('Fix Missing Alt Text', 'llmagnet-llm-txt-generator')}</h2>
                <button 
                  onClick={() => setIsAltTextModalOpen(false)}
                  className="text-gray-500 hover:text-gray-700"
                  disabled={isUpdatingAltText}
                >
                  <svg xmlns="http://www.w3.org/2000/svg" className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                  </svg>
                </button>
              </div>
              
              
              <div className="space-y-4">
                <p className="text-sm text-gray-600">
                  {sprintf(
                    _n(
                      '%d image is missing alt text. Adding descriptive alt text improves accessibility and can help LLMs better understand your images.',
                      '%d images are missing alt text. Adding descriptive alt text improves accessibility and can help LLMs better understand your images.',
                      imagesWithoutAlt.length,
                      'llmagnet-llm-txt-generator'
                    ),
                    imagesWithoutAlt.length
                  )}
                </p>
                
                {/* Direct HTML form submission as a last resort */}
                <form 
                  method="post" 
                  action="#"
                  onSubmit={(e) => {
                    e.preventDefault();
                    console.log('Form submitted');
                    // We'll handle the submission manually
                    return false;
                  }}
                >
                  <input type="hidden" name="action" value="llmagnet_ai_seo_update_alt_text" />
                  <input type="hidden" name="nonce" value={window.llmagnetDashboardData.nonce} />
                  
                  <div className="grid grid-cols-1 gap-4">
                    {imagesWithoutAlt.map((image) => (
                      <div key={`${image.id}-${image.url}`} className="border border-gray-200 rounded-md p-4 flex items-start gap-4">
                        <div className="w-24 h-24 flex-shrink-0 bg-gray-100 rounded-md overflow-hidden">
                          <img 
                            src={image.preview_url} 
                            alt="" 
                            className="w-full h-full object-cover"
                            onError={(e) => {
                              // Fallback if thumbnail doesn't load
                              const target = e.target as HTMLImageElement;
                              target.onerror = null;
                              target.src = image.url;
                            }}
                          />
                        </div>
                        <div className="flex-1">
                          <div className="mb-2">
                            <h4 className="font-medium text-gray-900">{image.post_title}</h4>
                            <div className="text-xs text-gray-500 mb-1">
                              {sprintf(__('Type: %s image', 'llmagnet-llm-txt-generator'), image.type.charAt(0).toUpperCase() + image.type.slice(1))}
                            </div>
                          </div>
                          <div>
                            <Label htmlFor={`alt-text-${image.id}`} className="text-sm font-medium text-gray-700 mb-1 block">
                              {__('Alt Text', 'llmagnet-llm-txt-generator')}
                            </Label>
                            <input
                              id={`alt-text-${image.id}`}
                              name={`alt_text_${image.id}`}
                              type="text"
                              value={imageAltTexts[image.id] || ''}
                              onChange={(e) => setImageAltTexts({...imageAltTexts, [image.id]: e.target.value})}
                              placeholder={__('Describe this image...', 'llmagnet-llm-txt-generator')}
                              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                            />
                            {/* Make sure we have a valid numeric ID */}
                            {image && image.id && Number(image.id) > 0 && (
                              <input 
                                type="hidden" 
                                name="image_ids[]" 
                                value={Number(image.id)} 
                                data-post-title={image.post_title || 'unknown'}
                              />
                            )}
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                  
                  <input 
                    type="hidden" 
                    name="images_data" 
                    value={JSON.stringify(
                      Object.keys(imageAltTexts).map(id => ({
                        id: parseInt(id),
                        alt_text: imageAltTexts[parseInt(id)]
                      }))
                    )} 
                  />
                  
                  <div className="mt-6 flex justify-end gap-2">
                    <Button
                      type="button"
                      variant="outline"
                      onClick={() => setIsAltTextModalOpen(false)}
                      disabled={isUpdatingAltText}
                    >
                      {__('Cancel', 'llmagnet-llm-txt-generator')}
                    </Button>
                    <Button
                      type="button"
                      variant="default"
                      disabled={isUpdatingAltText}
                      onClick={() => {
                        console.log('Submit button clicked - Simplified approach');
                        
                        // Show saving state
                        setIsUpdatingAltText(true);
                        
                        // Simplified approach - use fetch directly
                        const submitWithFetch = async () => {
                          try {
                            console.log('Images without alt:', imagesWithoutAlt);
                            console.log('Image alt texts:', imageAltTexts);
                            
                            // Debug the imagesWithoutAlt structure
                            console.log('Images without alt structure:', JSON.stringify(imagesWithoutAlt, null, 2));
                            
                            // Collect form data directly from the form inputs
                            const form = document.querySelector('form');
                            const formInputs = form?.querySelectorAll('input[name^="alt_text_"]');
                            const imageIdInputs = form?.querySelectorAll('input[name="image_ids[]"]');
                            let imagesData: Array<{id: number, url?: string, alt_text: string}> = [];
                            
                            console.log('Form inputs found:', formInputs?.length);
                            console.log('Image ID inputs found:', imageIdInputs?.length);
                            
                            // First try to collect data from actual form inputs
                            if (formInputs && formInputs.length > 0) {
                              formInputs.forEach((element) => {
                                const input = element as HTMLInputElement;
                                const nameMatch = input.name.match(/alt_text_(\d+)/);
                                if (nameMatch && nameMatch[1]) {
                                  // Ensure we have a valid numeric ID
                                  const id = Number(nameMatch[1]);
                                  const altText = input.value.trim();
                                  
                                  console.log(`Processing input for ID ${id}, type: ${typeof id}, value: ${id}`);
                                  
                                  // Only include if we have a valid ID and either user-entered text or we can generate one
                                  // Find the corresponding image to get post title and URL
                                  const image = imagesWithoutAlt.find(img => Number(img.id) === id);
                                  const generatedAltText = image ? `Image from ${image.post_title || 'website'}` : 'Image from website';
                                  
                                  // Always include the URL, even if the ID is invalid
                                  imagesData.push({ 
                                    id: !isNaN(id) && id > 0 ? id : 0, 
                                    url: image?.url || image?.preview_url || '',
                                    alt_text: altText || generatedAltText 
                                  });
                                  console.log(`Added image ID ${id} with URL: ${image?.url || image?.preview_url || 'none'} and alt text: ${altText || generatedAltText}`);
                                }
                              });
                            } 
                            // If no form inputs found, fall back to React state
                            else if (Object.keys(imageAltTexts).length > 0) {
                              console.log('No form inputs found, using React state');
                              Object.keys(imageAltTexts).forEach(idStr => {
                                const id = Number(idStr);
                                const altText = imageAltTexts[id];
                                // Find the image to get the URL
                                const image = imagesWithoutAlt.find(img => Number(img.id) === id);
                                // Always include the URL, even if the ID is invalid
                                imagesData.push({ 
                                  id: !isNaN(id) && id > 0 ? id : 0, 
                                  url: image?.url || image?.preview_url || '',
                                  alt_text: altText || `Image from website` 
                                });
                                console.log(`Added image ID ${id} with URL: ${image?.url || image?.preview_url || 'none'} and alt text: ${altText || 'Image from website'}`);
                              });
                            } 
                            // Last resort: generate alt text for all images without alt
                            else if (imagesWithoutAlt.length > 0) {
                              console.log('No form inputs or React state, generating alt text for all images');
                              imagesWithoutAlt.forEach(image => {
                                const id = Number(image.id);
                                // Always include the URL, even if the ID is invalid
                                // The backend will use the URL to find the correct attachment ID
                                imagesData.push({ 
                                  id: !isNaN(id) && id > 0 ? id : 0, 
                                  url: image.url || image.preview_url || '',
                                  alt_text: `Image from ${image.post_title || 'website'}` 
                                });
                                console.log(`Added image ID ${id} with URL: ${image.url || image.preview_url || 'none'} and alt text: Image from ${image.post_title || 'website'}`);
                              });
                            }
                            
                            // If we still don't have any images, show an alert
                            if (imagesData.length === 0) {
                              console.log('No images to update');
                              alert('No images to update. Please try the "Click to Update All Images with Alt Text" button instead.');
                              setIsUpdatingAltText(false);
                              return;
                            }
                            
                            console.log('Final images data to submit:', imagesData);
                            
                            // Create form data
                            const formData = new FormData();
                            formData.append('action', 'llmagnet_ai_seo_update_alt_text');
                            formData.append('nonce', window.llmagnetDashboardData.nonce);
                            
                            // Add both JSON data and individual fields for maximum compatibility
                            formData.append('images_data', JSON.stringify(imagesData));
                            
                            // Also add individual fields
                            imagesData.forEach(image => {
                              // Skip invalid IDs
                              const id = Number(image.id);
                              if (isNaN(id) || id <= 0) {
                                console.log(`Skipping invalid image ID: ${image.id}, type: ${typeof image.id}`);
                                return;
                              }
                              
                              // Use numeric ID to ensure it's a valid attachment ID
                              formData.append(`alt_text_${id}`, image.alt_text);
                              formData.append('image_ids[]', id.toString());
                              console.log(`Added form field alt_text_${id} with value: ${image.alt_text}`);
                            });
                            
                            console.log('Form data prepared with both JSON and individual fields');
                            
                            // Send the request
                            const response = await fetch(window.llmagnetDashboardData.ajaxUrl, {
                              method: 'POST',
                              body: formData,
                              credentials: 'same-origin'
                            });
                            
                            // Parse the response
                            const result = await response.json();
                            
                            if (result.success) {
                              console.log('Alt text updated successfully:', result);
                              
                              // Update the images without alt text
                              if (result.data && result.data.imagesWithoutAlt) {
                                setImagesWithoutAlt(result.data.imagesWithoutAlt);
                              }
                              
                              // Show success message
                              alert('Alt text updated successfully!');
                              
                              // Close modal
                              setIsAltTextModalOpen(false);
                              
                              // Reset state
                              setImageAltTexts({});
                              
                              // Reload the page to refresh the data
                              window.location.reload();
                            } else {
                              console.error('Error updating alt text:', result);
                              alert('Error updating alt text: ' + (result.data?.message || 'Unknown error'));
                            }
                          } catch (error) {
                            console.error('Error in fetch submission:', error);
                            alert('Error updating alt text. Please try again or use the direct link.');
                          } finally {
                            setIsUpdatingAltText(false);
                          }
                        };
                        
                        // Execute the submission
                        submitWithFetch();
                      }}
                    >
                      {isUpdatingAltText ? __('Saving...', 'llmagnet-llm-txt-generator') : __('Save Alt Text', 'llmagnet-llm-txt-generator')}
                    </Button>
                  </div>
                </form>
                
                {/* Direct link as an absolute last resort */}
                {/* <div className="mt-6 text-center">
                  <div className="p-3 bg-yellow-50 border border-yellow-200 rounded-md">
                    <p className="text-sm text-yellow-700 mb-2">
                      <strong>Important:</strong> If the Save button doesn't work, please use this direct link instead:
                    </p>
                    <div className="flex flex-col gap-2">
                      <a 
                        href={`${window.llmagnetDashboardData.ajaxUrl}?action=llmagnet_ai_seo_update_alt_text&nonce=${window.llmagnetDashboardData.nonce}&direct=1&simple=1&force_lookup=1&debug=1`}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-block px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700"
                      >
                        Click to Update All Images with Alt Text
                      </a>
                      
                      <button
                        type="button"
                        className="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700"
                        onClick={() => {
                          // Add some test data for debugging
                          const testData = {
                            1: "Test alt text 1",
                            2: "Test alt text 2",
                            3: "Test alt text 3"
                          };
                          setImageAltTexts(testData);
                          console.log("Added test data to imageAltTexts:", testData);
                          alert("Test data added. Try the Save button now.");
                        }}
                      >
                        Add Test Data
                      </button>
                      
                      <button
                        type="button"
                        className="px-4 py-2 bg-purple-600 text-white rounded-md hover:bg-purple-700 mt-2"
                        onClick={() => {
                          // Debug the current image data
                          console.log('DEBUG - Images without alt:', imagesWithoutAlt);
                          console.log('DEBUG - First image ID type:', typeof imagesWithoutAlt[0]?.id);
                          console.log('DEBUG - First image ID value:', imagesWithoutAlt[0]?.id);
                          
                          // Check form inputs
                          const form = document.querySelector('form');
                          const altInputs = form?.querySelectorAll('input[name^="alt_text_"]');
                          const idInputs = form?.querySelectorAll('input[name="image_ids[]"]');
                          
                          console.log('DEBUG - Alt text inputs:', altInputs?.length);
                          console.log('DEBUG - Image ID inputs:', idInputs?.length);
                          
                          // Check values of ID inputs
                          if (idInputs && idInputs.length > 0) {
                            idInputs.forEach((element, index) => {
                              const input = element as HTMLInputElement;
                              console.log(`DEBUG - Image ID input ${index}:`, input.value, 'type:', typeof input.value);
                            });
                          }
                          
                          alert("Debug info logged to console. Check browser developer tools.");
                        }}
                      >
                        Debug Image Data
                      </button>
                    </div>
                    
                    <p className="text-xs text-yellow-600 mt-2">
                      This will open a new window, add placeholder alt text to all images without alt text, regenerate the llms.txt file, and then close automatically.
                    </p>
                    <p className="text-xs text-yellow-600 mt-1">
                      <strong>Note:</strong> This will use "Image from [Post Title]" as the alt text for all images.
                    </p>
                    
                    <div className="mt-2 p-2 bg-gray-100 rounded text-xs">
                      <p className="font-bold">Debug Info:</p>
                      <p>Images without alt: {imagesWithoutAlt.length}</p>
                      <p>Image alt texts entries: {Object.keys(imageAltTexts).length}</p>
                      <p>First few images without alt:</p>
                      <pre className="overflow-auto max-h-20 text-[10px]">
                        {JSON.stringify(imagesWithoutAlt.slice(0, 2), null, 2)}
                      </pre>
                    </div>
                  </div>
                </div> */}
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
