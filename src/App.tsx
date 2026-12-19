import { ScreenLoader } from './components/screen-loader';
import { StatusBox } from './components/status-box';
import { SettingsForm } from './components/settings-form';
import { AdminBar } from './components/admin-bar';
import { trackLlmsTxtGenerated, trackSettingsSaved } from './lib/mixpanel';
import { useBootstrap } from './hooks/use-bootstrap';
import { __ } from './lib/i18n';

export default function App() {
  const { data, setData, isLoading, error } = useBootstrap('llmagnetLlmsTxtAdmin', {
    deferred: true,
    missingMessage: __('WordPress admin data not found.', 'llmagnet-llm-txt-generator'),
  });

  const handleGenerateNow = async () => {
    try {
      const formData = new FormData();
      formData.append('action', 'llmagnet_ai_seo_generate_now');
      formData.append('nonce', window.llmagnetLlmsTxtAdmin.nonce);

      const response = await fetch(window.llmagnetLlmsTxtAdmin.ajaxUrl, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
      });

      const result = await response.json();
      trackLlmsTxtGenerated(result.success, 'settings', result.data?.message);

      return {
        success: result.success,
        message: result.data?.message || __('Unknown error', 'llmagnet-llm-txt-generator'),
        timestamp: result.data?.timestamp,
      };
    } catch (error) {
      console.error('Error generating LLMS.txt:', error);
      trackLlmsTxtGenerated(false, 'settings', 'Network error');
      return {
        success: false,
        message: __('Error generating LLMS.txt. Please check server permissions.', 'llmagnet-llm-txt-generator'),
      };
    }
  };

  const handleSaveSettings = async (newSettings: any) => {
    try {
      const formData = new FormData();
      formData.append('action', 'llmagnet_ai_seo_save_settings');
      formData.append('nonce', window.llmagnetLlmsTxtAdmin.nonce);
      formData.append('settings', JSON.stringify(newSettings));

      const response = await fetch(window.llmagnetLlmsTxtAdmin.ajaxUrl, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
      });

      const result = await response.json();

      if (result.success) {
        trackSettingsSaved('llms_txt', Object.keys(newSettings));
        alert(__('Settings saved successfully.', 'llmagnet-llm-txt-generator'));

        // Update local state with new settings
        if (data) {
          setData({
            ...data,
            settings: newSettings,
          });
        }
      } else {
        alert(
          __('Error saving settings:', 'llmagnet-llm-txt-generator') +
            ' ' +
            (result.data?.message || __('Unknown error', 'llmagnet-llm-txt-generator')),
        );
      }
    } catch (error) {
      console.error('Error saving settings:', error);
      alert(__('Error saving settings. Please try again.', 'llmagnet-llm-txt-generator'));
    }
  };

  if (isLoading) {
    return <ScreenLoader />;
  }

  if (error || !data) {
    return <div className="p-4 text-red-600">{error || __('Unknown error', 'llmagnet-llm-txt-generator')}</div>;
  }

  return (
    <div className="llms-txt-react-app">
      <AdminBar />
      <div className="wrap">
        <StatusBox
          rootPath={data.rootPath}
          lastGenerated={data.lastGenerated}
          onGenerateNow={handleGenerateNow}
        />
        
        <SettingsForm
          settings={data.settings}
          postTypes={data.postTypes}
          imageData={data.imageData}
          onSubmit={handleSaveSettings}
        />
      </div>
    </div>
  );
} 