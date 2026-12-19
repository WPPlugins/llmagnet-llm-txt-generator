/**
 * Bot Traffic chart header: model multi-select + time-range/date picker
 * (extracted unchanged from dashboard-analytics.tsx — P2-2.1). Rendered via
 * the BotTrafficChart renderHeader slot; all state stays in the parent.
 */
import type { BotFilterContext } from '../bot-traffic-chart';
import type { TimeRangeType } from './constants';
import { __, sprintf } from '../../lib/i18n';

interface TimeRangeFilterProps {
  filterContext: BotFilterContext;
  timeRange: TimeRangeType;
  setTimeRange: (range: TimeRangeType) => void;
  startDate: string;
  setStartDate: (date: string) => void;
  endDate: string;
  setEndDate: (date: string) => void;
  customStartDate: string;
  setCustomStartDate: (date: string) => void;
  customEndDate: string;
  setCustomEndDate: (date: string) => void;
  showDatePicker: boolean;
  setShowDatePicker: (open: boolean) => void;
  showModelDropdown: boolean;
  setShowModelDropdown: (open: boolean) => void;
}

export function TimeRangeFilter({
  filterContext,
  timeRange,
  setTimeRange,
  startDate,
  setStartDate,
  endDate,
  setEndDate,
  customStartDate,
  setCustomStartDate,
  customEndDate,
  setCustomEndDate,
  showDatePicker,
  setShowDatePicker,
  showModelDropdown,
  setShowModelDropdown,
}: TimeRangeFilterProps) {
  const { activeBots, allBots, botLogos, toggleBot, selectAllBots, clearAllBots } =
    filterContext;

  const isDropdownOpen = showModelDropdown;
  const setIsDropdownOpen = setShowModelDropdown;

  const availableBots = allBots;

  // The chart may also count bots this dropdown does not list, so both the
  // label and the logo strip describe the listed models only.
  const activeBotsArray = availableBots.filter((bot) => activeBots.has(bot));
  const allListedSelected = availableBots.length > 0 && activeBotsArray.length === availableBots.length;

  // Get display text for the dropdown button
  const getDisplayText = () => {
    if (activeBotsArray.length === 0) return __('Select Models', 'llmagnet-llm-txt-generator');
    if (allListedSelected) return __('All Models', 'llmagnet-llm-txt-generator');
    if (activeBotsArray.length === 1) return activeBotsArray[0];
    /* translators: %d: number of selected models. */
    return sprintf(__('%d Models', 'llmagnet-llm-txt-generator'), activeBotsArray.length);
  };

  return (
    <>
      <div className="flex items-center justify-between mb-4">
        <div className="flex items-center gap-3">
          <h3 className="text-xl font-semibold text-gray-900">{__('Bot Traffic', 'llmagnet-llm-txt-generator')}</h3>
        </div>
        <div className="flex items-center gap-4">
          {/* Bot Filter Multi-Select Dropdown with logos */}
          <div className="relative flex items-center gap-2">
            {/* Selected bot logos - overlapping circles */}
            {activeBotsArray.length > 0 && (
              <div className="flex items-center">
                {activeBotsArray.slice(0, 5).map((bot, index) => (
                  <img
                    key={bot}
                    src={botLogos[bot]}
                    alt={bot}
                    className="w-6 h-6 rounded-full object-cover shadow-sm"
                    style={{
                      marginLeft: index === 0 ? 0 : '-8px',
                      zIndex: 10 - index,
                      border: '0.5px solid #e8e3de',
                    }}
                  />
                ))}
                {activeBotsArray.length > 5 && (
                  <span 
                    className="w-6 h-6 rounded-full bg-gray-200 border-2 border-white shadow-sm flex items-center justify-center text-xs font-medium text-gray-600"
                    style={{ marginLeft: '-8px', zIndex: 5 }}
                  >
                    +{activeBotsArray.length - 5}
                  </span>
                )}
              </div>
            )}
            
            {/* Dropdown button */}
            <button
              type="button"
              onClick={() => { setIsDropdownOpen(!isDropdownOpen); setShowDatePicker(false); }}
              aria-expanded={isDropdownOpen}
              aria-haspopup="listbox"
              className="flex min-w-[140px] items-center justify-between gap-2 rounded-md bg-white px-3 py-1.5 text-sm !border !border-gray-300 focus:border-purple-500 focus:outline-none focus:ring-2 focus:ring-purple-500"
            >
              <span>{getDisplayText()}</span>
              <svg className={`w-4 h-4 transition-transform ${isDropdownOpen ? 'rotate-180' : ''}`} fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 9l-7 7-7-7" />
              </svg>
            </button>
            
            {isDropdownOpen && (
              <div 
                className="absolute right-0 top-full mt-1 w-64 bg-white border border-gray-200 rounded-lg shadow-lg z-50 max-h-80 overflow-y-auto"
                onMouseLeave={() => setIsDropdownOpen(false)}
              >
                {/* All Models option */}
                <div 
                  className="px-3 py-2 hover:bg-purple-50 cursor-pointer border-b border-gray-100 flex items-center gap-2"
                  onClick={() => {
                    if (allListedSelected) {
                      clearAllBots();
                    } else {
                      selectAllBots();
                    }
                  }}
                >
                  <input 
                    type="checkbox" 
                    checked={allListedSelected}
                    onChange={() => {}}
                    aria-label={__('All Models', 'llmagnet-llm-txt-generator')}
                    className="w-4 h-4 text-purple-600 rounded border-gray-300 focus:ring-purple-500"
                  />
                  <span className="font-medium text-sm">{__('All Models', 'llmagnet-llm-txt-generator')}</span>
                </div>
                
                {/* Individual bot options */}
                {allBots.map(bot => (
                  <div
                    key={bot}
                    className="px-3 py-2 flex items-center gap-2 hover:bg-purple-50 cursor-pointer"
                    onClick={() => toggleBot(bot)}
                  >
                    <input
                      type="checkbox"
                      checked={activeBots.has(bot)}
                      onChange={() => {}}
                      aria-label={bot}
                      className="w-4 h-4 rounded border-gray-300 focus:ring-purple-500 text-purple-600"
                    />
                    <img
                      src={botLogos[bot]}
                      alt={bot}
                      className="w-5 h-5 rounded-full object-cover"
                      style={{ border: '0.5px solid #e8e3de' }}
                    />
                    <span className="text-sm flex-1">{bot}</span>
                  </div>
                ))}
              </div>
            )}
          </div>
          
          {/* Time Range Button with Picker */}
          <div className="relative">
            {/* Display button showing selected range */}
            <button
              onClick={() => { setShowDatePicker(!showDatePicker); setShowModelDropdown(false); }}
              aria-expanded={showDatePicker}
              aria-haspopup="dialog"
              className="flex items-center gap-2 rounded-md bg-white px-3 py-1.5 text-sm transition-colors !border !border-gray-300 hover:bg-gray-50 focus:border-purple-500 focus:outline-none focus:ring-2 focus:ring-purple-500"
            >
              <svg className="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
              </svg>
              <span className="font-medium">
                {timeRange === '7days' && __('Last 7 Days', 'llmagnet-llm-txt-generator')}
                {timeRange === '30days' && __('Last 30 Days', 'llmagnet-llm-txt-generator')}
                {timeRange === '90days' && __('Last 90 Days', 'llmagnet-llm-txt-generator')}
                {timeRange === 'custom' && startDate && endDate && (
                  `${new Date(startDate).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })} - ${new Date(endDate).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}`
                )}
                {timeRange === 'custom' && (!startDate || !endDate) && __('Custom Range', 'llmagnet-llm-txt-generator')}
              </span>
              <svg className={`w-4 h-4 text-gray-400 transition-transform ${showDatePicker ? 'rotate-180' : ''}`} fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 9l-7 7-7-7" />
              </svg>
            </button>
            
            {/* Date Range Picker Popup */}
            {showDatePicker && (
              <div 
                className="absolute right-0 top-full mt-2 bg-white rounded-xl shadow-xl border border-gray-200 p-5 z-50"
                style={{ minWidth: '340px' }}
              >
                <div className="flex items-center justify-between mb-4">
                  <h4 className="text-sm font-semibold text-gray-900">{__('Select Date Range', 'llmagnet-llm-txt-generator')}</h4>
                  <button
                    onClick={() => setShowDatePicker(false)}
                    aria-label={__('Close date picker', 'llmagnet-llm-txt-generator')}
                    className="text-gray-400 hover:text-gray-600 transition-colors"
                  >
                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                      <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                    </svg>
                  </button>
                </div>
                
                {/* Quick select tags */}
                <div className="flex flex-wrap gap-2 mb-4">
                  <button
                    onClick={() => {
                      setTimeRange('7days');
                      localStorage.setItem('llmagnet_timerange', '7days');
                      setShowDatePicker(false);
                    }}
                    className={`px-3 py-1.5 text-sm rounded-full transition-all ${
                      timeRange === '7days' 
                        ? 'bg-purple-600 text-white' 
                        : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                    }`}
                  >
                    {__('Last 7 Days', 'llmagnet-llm-txt-generator')}
                  </button>
                  <button
                    onClick={() => {
                      setTimeRange('30days');
                      localStorage.setItem('llmagnet_timerange', '30days');
                      setShowDatePicker(false);
                    }}
                    className={`px-3 py-1.5 text-sm rounded-full transition-all ${
                      timeRange === '30days' 
                        ? 'bg-purple-600 text-white' 
                        : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                    }`}
                  >
                    {__('Last 30 Days', 'llmagnet-llm-txt-generator')}
                  </button>
                  <button
                    onClick={() => {
                      setTimeRange('90days');
                      localStorage.setItem('llmagnet_timerange', '90days');
                      setShowDatePicker(false);
                    }}
                    className={`px-3 py-1.5 text-sm rounded-full transition-all ${
                      timeRange === '90days' 
                        ? 'bg-purple-600 text-white' 
                        : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                    }`}
                  >
                    {__('Last 90 Days', 'llmagnet-llm-txt-generator')}
                  </button>
                  <button
                    onClick={() => {
                      const today = new Date();
                      const quarterStart = new Date(today.getFullYear(), Math.floor(today.getMonth() / 3) * 3, 1);
                      setCustomStartDate(quarterStart.toISOString().split('T')[0]);
                      setCustomEndDate(today.toISOString().split('T')[0]);
                      setStartDate(quarterStart.toISOString().split('T')[0]);
                      setEndDate(today.toISOString().split('T')[0]);
                      setTimeRange('custom');
                      localStorage.setItem('llmagnet_timerange', 'custom');
                      localStorage.setItem('llmagnet_custom_start', quarterStart.toISOString().split('T')[0]);
                      localStorage.setItem('llmagnet_custom_end', today.toISOString().split('T')[0]);
                      setShowDatePicker(false);
                    }}
                    className="px-3 py-1.5 text-sm rounded-full bg-gray-100 text-gray-700 hover:bg-gray-200 transition-all"
                  >
                    {__('This Quarter', 'llmagnet-llm-txt-generator')}
                  </button>
                  <button
                    onClick={() => {
                      const today = new Date();
                      const yearStart = new Date(today.getFullYear(), 0, 1);
                      setCustomStartDate(yearStart.toISOString().split('T')[0]);
                      setCustomEndDate(today.toISOString().split('T')[0]);
                      setStartDate(yearStart.toISOString().split('T')[0]);
                      setEndDate(today.toISOString().split('T')[0]);
                      setTimeRange('custom');
                      localStorage.setItem('llmagnet_timerange', 'custom');
                      localStorage.setItem('llmagnet_custom_start', yearStart.toISOString().split('T')[0]);
                      localStorage.setItem('llmagnet_custom_end', today.toISOString().split('T')[0]);
                      setShowDatePicker(false);
                    }}
                    className="px-3 py-1.5 text-sm rounded-full bg-gray-100 text-gray-700 hover:bg-gray-200 transition-all"
                  >
                    {__('This Year', 'llmagnet-llm-txt-generator')}
                  </button>
                </div>
                
                {/* Divider */}
                <div className="border-t border-gray-200 my-4"></div>
                
                {/* Custom date inputs */}
                <div className="space-y-3">
                  <p className="text-xs font-medium text-gray-500 uppercase tracking-wide">{__('Custom Range', 'llmagnet-llm-txt-generator')}</p>
                  <div className="grid grid-cols-2 gap-3">
                    <div>
                      <label htmlFor="llmagnet-custom-range-from" className="block text-xs text-gray-600 mb-1">{__('From', 'llmagnet-llm-txt-generator')}</label>
                      <input
                        id="llmagnet-custom-range-from"
                        type="date"
                        value={customStartDate}
                        onChange={(e) => setCustomStartDate(e.target.value)}
                        max={customEndDate || undefined}
                        className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500"
                        style={{ border: '1px solid #d1d5db' }}
                      />
                    </div>
                    <div>
                      <label htmlFor="llmagnet-custom-range-to" className="block text-xs text-gray-600 mb-1">{__('To', 'llmagnet-llm-txt-generator')}</label>
                      <input
                        id="llmagnet-custom-range-to"
                        type="date"
                        value={customEndDate}
                        onChange={(e) => setCustomEndDate(e.target.value)}
                        min={customStartDate || undefined}
                        max={new Date().toISOString().split('T')[0]}
                        className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500"
                        style={{ border: '1px solid #d1d5db' }}
                      />
                    </div>
                  </div>
                  
                  {/* Apply custom range button */}
                  <button
                    onClick={() => {
                      if (customStartDate && customEndDate) {
                        setStartDate(customStartDate);
                        setEndDate(customEndDate);
                        setTimeRange('custom');
                        localStorage.setItem('llmagnet_timerange', 'custom');
                        localStorage.setItem('llmagnet_custom_start', customStartDate);
                        localStorage.setItem('llmagnet_custom_end', customEndDate);
                        setShowDatePicker(false);
                      }
                    }}
                    disabled={!customStartDate || !customEndDate}
                    className="w-full mt-2 rounded-lg bg-[#1B0C27] py-2 text-sm font-medium text-white transition-colors hover:bg-[#2D1245] disabled:cursor-not-allowed disabled:opacity-50"
                  >
                    {__('Apply Custom Range', 'llmagnet-llm-txt-generator')}
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </>
  );
}
