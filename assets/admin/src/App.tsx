import { useCallback, useEffect, useState } from '@wordpress/element';
import type { KeyboardEvent, ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import {
  LayoutDashboard,
  ListChecks,
  Undo2,
  PackageSearch,
  Search,
  Zap,
  Settings,
  Activity,
} from 'lucide-react';
import Dashboard from './components/Dashboard';
import Queue from './components/Queue';
import Undo from './components/Undo';
import Catalog from './components/Catalog';
import SearchReviews from './components/SearchReviews';
import AutoPilot from './components/AutoPilot';
import SettingsPage from './components/Settings';
import Health from './components/Health';

const TABS = [
  { id: 'dashboard', label: __('Dashboard', 'woo-ai-copilot'), icon: LayoutDashboard },
  { id: 'queue', label: __('Approval Queue', 'woo-ai-copilot'), icon: ListChecks },
  { id: 'undo', label: __('Undo', 'woo-ai-copilot'), icon: Undo2 },
  { id: 'catalog', label: __('Catalog Optimizer', 'woo-ai-copilot'), icon: PackageSearch },
  { id: 'search-reviews', label: __('Search & Reviews', 'woo-ai-copilot'), icon: Search },
  { id: 'autopilot', label: __('Auto-Pilot', 'woo-ai-copilot'), icon: Zap },
  { id: 'settings', label: __('Settings', 'woo-ai-copilot'), icon: Settings },
  { id: 'health', label: __('System Health', 'woo-ai-copilot'), icon: Activity },
];

const TAB_IDS = TABS.map((tab) => tab.id);

function initialTab(): string {
  const hash = window.location.hash.replace('#', '');
  return TAB_IDS.includes(hash) ? hash : 'dashboard';
}

export default function App() {
  const [tab, setTab] = useState<string>(initialTab);
  const [message, setMessage] = useState<string>('');

  const announce = useCallback((text: string) => {
    setMessage('');
    window.setTimeout(() => setMessage(String(text)), 30);
  }, []);

  useEffect(() => {
    if (window.location.hash.replace('#', '') !== tab) {
      window.history.replaceState(null, '', `#${tab}`);
    }
  }, [tab]);

  const selectTab = (next: string) => {
    setTab(next);
    const target = document.getElementById(`wac-tab-${next}`);
    if (target) {
      target.focus();
    }
  };

  const onKeyDown = (event: KeyboardEvent, index: number) => {
    if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') {
      return;
    }
    event.preventDefault();
    const delta = event.key === 'ArrowRight' ? 1 : -1;
    const nextIndex = (index + delta + TABS.length) % TABS.length;
    selectTab(TABS[nextIndex].id);
  };

  let panel: ReactNode = null;

  switch (tab) {
    case 'queue':
      panel = <Queue announce={announce} />;
      break;
    case 'undo':
      panel = <Undo announce={announce} />;
      break;
    case 'catalog':
      panel = <Catalog announce={announce} setTab={setTab} />;
      break;
    case 'search-reviews':
      panel = <SearchReviews announce={announce} />;
      break;
    case 'autopilot':
      panel = <AutoPilot announce={announce} />;
      break;
    case 'settings':
      panel = <SettingsPage announce={announce} />;
      break;
    case 'health':
      panel = <Health announce={announce} />;
      break;
    case 'dashboard':
    default:
      panel = <Dashboard announce={announce} setTab={setTab} />;
      break;
  }

  return (
    <div className="wac-min-h-screen wac-bg-background">
      <div className="wac-border-b wac-border-border wac-bg-card">
        <div className="wac-container wac-mx-auto wac-max-w-7xl wac-px-page">
          <header className="wac-py-6">
            <h1 className="wac-text-2xl wac-font-semibold wac-tracking-tight">
              {__('WooCommerce AI Store Copilot', 'woo-ai-copilot')}
            </h1>
            <p className="wac-mt-1 wac-text-sm wac-text-muted-foreground">
              {__('AI-assisted catalog, search, review, and store analytics with human approval and 30-day undo.', 'woo-ai-copilot')}
            </p>
          </header>

          <nav className="wac-tabs" role="tablist" aria-label={__('AI Copilot sections', 'woo-ai-copilot')}>
            {TABS.map((item, index) => {
              const Icon = item.icon;
              return (
                <button
                  key={item.id}
                  id={`wac-tab-${item.id}`}
                  type="button"
                  role="tab"
                  aria-selected={tab === item.id}
                  aria-controls={`wac-panel-${item.id}`}
                  tabIndex={tab === item.id ? 0 : -1}
                  className={tab === item.id ? 'wac-tab is-active' : 'wac-tab'}
                  onClick={() => selectTab(item.id)}
                  onKeyDown={(event) => onKeyDown(event, index)}
                >
                  <Icon className="wac-h-4 wac-w-4" />
                  {item.label}
                </button>
              );
            })}
          </nav>
        </div>
      </div>

      <main className="wac-container wac-mx-auto wac-max-w-7xl wac-px-page wac-py-6">
        <div className="wac-live wac-mb-4" role="status" aria-live="polite">
          {message}
        </div>

        <div
          id={`wac-panel-${tab}`}
          role="tabpanel"
          aria-labelledby={`wac-tab-${tab}`}
          tabIndex={-1}
        >
          {panel}
        </div>
      </main>
    </div>
  );
}