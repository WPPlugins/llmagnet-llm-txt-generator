import React from 'react'
import { Overview } from './components/overview'
import { OnboardingWizard } from './components/onboarding-wizard'
import { trackLlmsTxtGenerated, trackOnboardingReopened } from './lib/mixpanel'
import { initEntry, useBootstrap } from './hooks/use-bootstrap'
import { __ } from './lib/i18n'
import './index.css'

// Init Mixpanel before React mount
initEntry('llmagnetDashboardData', 'Dashboard');

export function DashboardApp() {
  const { data, setData } = useBootstrap('llmagnetDashboardData');
  const initOb = data?.onboarding;
  const [showOnboarding, setShowOnboarding] = React.useState(
    () => !!(initOb && !initOb.completed && (!initOb.dismissed || Object.values(initOb.steps).some(Boolean))),
  );
  const [onboardingDismissed, setOnboardingDismissed] = React.useState(() => initOb?.dismissed ?? false);
  const [onboardingCompleted, setOnboardingCompleted] = React.useState(() => initOb?.completed ?? false);

  const handleGenerateNow = async () => {
    if (!data) return { success: false, message: __('No data available', 'llmagnet-llm-txt-generator') };

    try {
      const formData = new FormData();
      formData.append('action', 'llmagnet_ai_seo_generate_now');
      formData.append('nonce', data.nonce);

      const response = await fetch(data.ajaxUrl, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
      });

      const result = await response.json();
      trackLlmsTxtGenerated(result.success, 'dashboard', result.data?.message);

      return {
        success: result.success,
        message: result.data?.message || __('Unknown error', 'llmagnet-llm-txt-generator'),
        timestamp: result.data?.timestamp,
      };
    } catch (error) {
      console.error('Error generating LLMS.txt:', error);
      trackLlmsTxtGenerated(false, 'dashboard', 'Network error');
      return {
        success: false,
        message: __('Error generating LLMS.txt. Please check server permissions.', 'llmagnet-llm-txt-generator'),
      };
    }
  };

  const handleReopenOnboarding = async () => {
    trackOnboardingReopened();
    try {
      const apiRoot = window.wpApiSettings?.root || '/wp-json/';
      const nonce = window.wpApiSettings?.nonce || '';
      const res = await fetch(`${apiRoot}llm-analytics/v1/onboarding/status`, {
        headers: { 'X-WP-Nonce': nonce },
        credentials: 'same-origin',
      });
      const json = await res.json();
      if (json.steps && data?.onboarding) {
        setData(prev => {
          if (!prev?.onboarding) return prev;
          return { ...prev, onboarding: { ...prev.onboarding, steps: json.steps } };
        });
      }
    } catch (e) {
      console.error('Error fetching onboarding status:', e);
    }
    setShowOnboarding(true);
  };

  if (!data) {
    return <div className="p-4 text-red-600">{__('Dashboard data not found.', 'llmagnet-llm-txt-generator')}</div>;
  }

  return (
    <div className="llms-txt-react-app">
      <div className="wrap">
        <Overview 
          data={data}
          onGenerateNow={handleGenerateNow}
          onboardingDismissed={onboardingDismissed && !onboardingCompleted}
          onboardingSteps={data.onboarding?.steps}
          onReopenOnboarding={handleReopenOnboarding}
        />
      </div>
      {showOnboarding && data.onboarding && (
        <OnboardingWizard
          data={data.onboarding}
          userDisplayName={data.onboardingUserDisplayName ?? ''}
          onGenerateNow={handleGenerateNow}
          onDismiss={() => {
            setShowOnboarding(false);
            setOnboardingDismissed(true);
          }}
          onComplete={() => {
            setShowOnboarding(false);
            setOnboardingCompleted(true);
            setOnboardingDismissed(false);
          }}
        />
      )}
    </div>
  );
}

