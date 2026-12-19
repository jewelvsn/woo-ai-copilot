import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { apiGet, apiPost, errorMessage } from '../lib/api';
import type { PublicSettings, RouterPreset } from '../lib/types';
import {
  Alert,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Checkbox,
  Input,
  Label,
  Select,
} from '../ui';
import {
  Bot,
  DollarSign,
  Loader2,
  Megaphone,
  Shield,
  AlertCircle,
} from 'lucide-react';
import { cn } from '../lib/cn';

const PROVIDERS = [
  { value: 'openai', label: __('OpenAI', 'woo-ai-copilot') },
  { value: 'anthropic', label: __('Anthropic', 'woo-ai-copilot') },
  { value: 'gemini', label: __('Google Gemini', 'woo-ai-copilot') },
  { value: 'router', label: __('OpenAI-compatible router', 'woo-ai-copilot') },
];

const ROUTER_PRESETS: Record<string, RouterPreset> =
  (window.wacAdmin && window.wacAdmin.routerPresets) || {
    custom: {
      label: __('Custom endpoint', 'woo-ai-copilot'),
      base_url: '',
      model_placeholder: 'model-id',
      key_required: false,
    },
  };

const BRAND_VOICE_FIELDS = [
  { key: 'tone', label: __('Tone', 'woo-ai-copilot'), help: __('Example: helpful, expert, warm', 'woo-ai-copilot') },
  { key: 'audience', label: __('Audience', 'woo-ai-copilot'), help: __('Who the copy is written for.', 'woo-ai-copilot') },
  { key: 'style', label: __('Style', 'woo-ai-copilot'), help: __('Formatting and voice preferences.', 'woo-ai-copilot') },
  { key: 'banned_words', label: __('Banned words', 'woo-ai-copilot'), help: __('Comma-separated words the AI must avoid.', 'woo-ai-copilot') },
  { key: 'language', label: __('Language', 'woo-ai-copilot'), help: __('Locale such as en_US.', 'woo-ai-copilot') },
];

const SECTIONS = [
  { id: 'provider', label: __('AI Provider', 'woo-ai-copilot'), icon: Bot },
  { id: 'budgets', label: __('Budgets & Limits', 'woo-ai-copilot'), icon: DollarSign },
  { id: 'brand', label: __('Brand Voice', 'woo-ai-copilot'), icon: Megaphone },
  { id: 'privacy', label: __('Data & Privacy', 'woo-ai-copilot'), icon: Shield },
] as const;

type SectionId = (typeof SECTIONS)[number]['id'];
type Numeric = number | string;

interface FormState {
  provider: string;
  models: Record<string, string>;
  use_aivmcp_key: boolean;
  daily_call_cap: Numeric;
  monthly_call_cap: Numeric;
  daily_budget_usd: Numeric;
  monthly_budget_usd: Numeric;
  brand_voice: Record<string, string>;
  router: {
    preset: string;
    base_url: string;
    pricing: { input: Numeric; output: Numeric };
  };
  delete_data_on_uninstall: boolean;
}

interface SettingsResponse {
  settings: PublicSettings;
}

interface Props {
  announce: (text: string) => void;
}

function formFrom(settings: PublicSettings): FormState {
  return {
    provider: settings.provider || 'openai',
    models: { ...(settings.models || {}) },
    use_aivmcp_key: Boolean(settings.use_aivmcp_key),
    daily_call_cap: settings.daily_call_cap ?? 100,
    monthly_call_cap: settings.monthly_call_cap ?? 2000,
    daily_budget_usd: settings.daily_budget_usd ?? 5,
    monthly_budget_usd: settings.monthly_budget_usd ?? 50,
    brand_voice: { ...(settings.brand_voice || {}) },
    router: {
      preset: settings.router?.preset || 'custom',
      base_url: settings.router?.base_url || '',
      pricing: {
        input: Number(settings.router?.pricing?.input ?? 0),
        output: Number(settings.router?.pricing?.output ?? 0),
      },
    },
    delete_data_on_uninstall: Boolean(settings.delete_data_on_uninstall),
  };
}

export default function Settings({ announce }: Props) {
  const [settings, setSettings] = useState<PublicSettings | null>(null);
  const [form, setForm] = useState<FormState | null>(null);
  const [newKey, setNewKey] = useState('');
  const [removeKey, setRemoveKey] = useState(false);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [testing, setTesting] = useState(false);
  const [error, setError] = useState('');
  const [section, setSection] = useState<SectionId>('provider');

  const hydrate = (publicSettings: PublicSettings) => {
    setSettings(publicSettings);
    setForm(formFrom(publicSettings));
    setNewKey('');
    setRemoveKey(false);
  };

  const fetchSettings = () => {
    setLoading(true);
    setError('');
    apiGet<SettingsResponse>('/settings')
      .then((res) => {
        hydrate(res.settings || ({} as PublicSettings));
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  };

  useEffect(() => {
    fetchSettings();
  }, []);

  const updateField = <K extends keyof FormState>(key: K, value: FormState[K]) => {
    setForm((prev) => (prev ? { ...prev, [key]: value } : prev));
  };

  const updateProvider = (value: string) => {
    updateField('provider', value);
    setNewKey('');
    setRemoveKey(false);
  };

  const updateRouter = (key: 'preset' | 'base_url', value: string) => {
    setForm((prev) => (prev ? { ...prev, router: { ...prev.router, [key]: value } } : prev));
  };

  const updateRouterPricing = (key: 'input' | 'output', value: Numeric) => {
    setForm((prev) =>
      prev
        ? {
            ...prev,
            router: {
              ...prev.router,
              pricing: { ...prev.router.pricing, [key]: value },
            },
          }
        : prev
    );
  };

  const updateRouterPreset = (preset: string) => {
    const presetData = ROUTER_PRESETS[preset] || {};
    setForm((prev) =>
      prev
        ? {
            ...prev,
            router: {
              ...prev.router,
              preset,
              base_url: presetData.base_url ?? '',
            },
          }
        : prev
    );
  };

  const updateModel = (value: string) => {
    setForm((prev) =>
      prev
        ? {
            ...prev,
            models: { ...prev.models, [prev.provider]: value },
          }
        : prev
    );
  };

  const updateBrandVoice = (key: string, value: string) => {
    setForm((prev) =>
      prev
        ? {
            ...prev,
            brand_voice: { ...prev.brand_voice, [key]: value },
          }
        : prev
    );
  };

  const buildPayload = () => {
    if (!form) {
      return {};
    }

    const payload: Record<string, unknown> = { ...form };

    if (newKey.trim() !== '') {
      payload.api_keys = { [form.provider]: newKey.trim() };
    }

    if (removeKey) {
      payload.remove_api_keys = [form.provider];
    }

    return payload;
  };

  const persist = () => {
    return apiPost<SettingsResponse>('/settings', buildPayload()).then((res) => {
      hydrate(res.settings || ({} as PublicSettings));
      return res;
    });
  };

  const save = () => {
    setSaving(true);
    setError('');
    persist()
      .then(() => {
        announce(__('Settings saved.', 'woo-ai-copilot'));
        setSaving(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setSaving(false);
      });
  };

  const testConnection = () => {
    if (!form) {
      return;
    }
    setTesting(true);
    setError('');

    // Persist the current form first so router URL, model, preset, and
    // pricing edits are what gets tested, not the previously saved values.
    persist()
      .then(() => apiPost('/ai/test-connection', { provider: form.provider }))
      .then(() => {
        announce(__('Connection successful.', 'woo-ai-copilot'));
        setTesting(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setTesting(false);
      });
  };

  if (loading) {
    return (
      <Card>
        <CardContent className="wac-flex wac-items-center wac-justify-center wac-py-16">
          <Loader2 className="wac-mr-2 wac-h-5 wac-w-5 wac-animate-spin wac-text-muted-foreground" />
          <span className="wac-text-sm wac-text-muted-foreground">
            {__('Loading settings…', 'woo-ai-copilot')}
          </span>
        </CardContent>
      </Card>
    );
  }

  if (!settings || !form) {
    return (
      <Alert variant="destructive" className="notice-error">
        <AlertCircle className="wac-mr-2 wac-h-4 wac-w-4" />
        <div>
          <p>{error || __('Settings could not be loaded.', 'woo-ai-copilot')}</p>
          <Button variant="outline" size="sm" className="wac-mt-2" onClick={fetchSettings}>
            {__('Retry', 'woo-ai-copilot')}
          </Button>
        </div>
      </Alert>
    );
  }

  const provider = form.provider;
  const hasStoredKey = Boolean(settings.api_keys && settings.api_keys[provider]);
  const keyLocked = Boolean(settings.api_keys_locked && settings.api_keys_locked[provider]);
  const busy = saving || testing;
  const router = form.router;
  const routerPreset = ROUTER_PRESETS[router.preset] || null;
  const routerKeyOptional = provider === 'router' && routerPreset && routerPreset.key_required === false;
  const routerModelPlaceholder = (routerPreset && routerPreset.model_placeholder) || 'model-id';

  const sectionTabs = SECTIONS.map((item, index) => {
    const Icon = item.icon;
    const active = section === item.id;
    return (
      <button
        key={item.id}
        id={`wac-settings-tab-${item.id}`}
        type="button"
        role="tab"
        aria-selected={active}
        aria-controls={`wac-settings-section-${item.id}`}
        tabIndex={active ? 0 : -1}
        className={cn(
          'wac-inline-flex wac-items-center wac-gap-2 wac-border-b-2 wac-px-3 wac-py-2.5 wac-text-sm wac-font-medium wac-transition-colors',
          active
            ? 'wac-border-primary wac-text-primary'
            : 'wac-border-transparent wac-text-muted-foreground hover:wac-text-foreground'
        )}
        onClick={() => setSection(item.id)}
        onKeyDown={(event) => {
          if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') {
            return;
          }
          event.preventDefault();
          const delta = event.key === 'ArrowRight' ? 1 : -1;
          const nextIndex = (index + delta + SECTIONS.length) % SECTIONS.length;
          setSection(SECTIONS[nextIndex].id);
          document.getElementById(`wac-settings-tab-${SECTIONS[nextIndex].id}`)?.focus();
        }}
      >
        <Icon className="wac-h-4 wac-w-4" />
        {item.label}
      </button>
    );
  });

  return (
    <div className="wac-space-y-6">
      {error && (
        <Alert variant="destructive" className="notice-error">
          <AlertCircle className="wac-mr-2 wac-h-4 wac-w-4" />
          <p>{error}</p>
        </Alert>
      )}

      {!settings.encryption_available && (
        <Alert variant="destructive" className="notice-error">
          <AlertCircle className="wac-mr-2 wac-h-4 wac-w-4" />
          <p>
            {__('No authenticated encryption extension is available. API keys cannot be stored safely on this server.', 'woo-ai-copilot')}
          </p>
        </Alert>
      )}

      <Card>
        <CardHeader>
          <CardTitle>{__('Settings', 'woo-ai-copilot')}</CardTitle>
          <p className="wac-text-sm wac-text-muted-foreground">
            {__('Configure the AI provider, budgets, brand voice, and privacy behavior for the copilot.', 'woo-ai-copilot')}
          </p>
        </CardHeader>
        <CardContent>
          <div
            role="tablist"
            aria-label={__('Settings sections', 'woo-ai-copilot')}
            className="wac-flex wac-flex-wrap wac-border-b wac-border-border"
          >
            {sectionTabs}
          </div>

          <div className="wac-pt-6">
            {/* AI Provider */}
            <div
              id="wac-settings-section-provider"
              role="tabpanel"
              aria-labelledby="wac-settings-tab-provider"
              hidden={section !== 'provider'}
              className="wac-space-y-6"
            >
              <div className="wac-grid wac-grid-cols-1 wac-gap-4 md:wac-grid-cols-2">
                <div>
                  <Label htmlFor="wac-provider">{__('Provider', 'woo-ai-copilot')}</Label>
                  <Select
                    id="wac-provider"
                    value={provider}
                    onChange={(e) => updateProvider(e.target.value)}
                    className="wac-mt-1"
                  >
                    {PROVIDERS.map((item) => (
                      <option key={item.value} value={item.value}>
                        {item.label}
                      </option>
                    ))}
                  </Select>
                </div>

                <div>
                  <Label htmlFor="wac-model">{__('Model', 'woo-ai-copilot')}</Label>
                  <Input
                    id="wac-model"
                    type="text"
                    value={(form.models && form.models[provider]) || ''}
                    onChange={(e) => updateModel(e.target.value)}
                    placeholder={provider === 'router' ? routerModelPlaceholder : ''}
                    className="wac-mt-1"
                  />
                  <span className="wac-field-help wac-mt-1 wac-block wac-text-xs wac-text-muted-foreground">
                    {provider === 'router'
                      ? __('Enter the exact model ID from your router. Leave pricing below at 0 if unknown; calls still run and cost is recorded as Unknown.', 'woo-ai-copilot')
                      : __('The model must have pricing configured or AI calls will be blocked by CostGuard.', 'woo-ai-copilot')}
                  </span>
                </div>

                <div className="md:wac-col-span-2">
                  <Label htmlFor="wac-api-key">{__('API Key', 'woo-ai-copilot')}</Label>
                  <Input
                    id="wac-api-key"
                    type="password"
                    autoComplete="new-password"
                    value={newKey}
                    onChange={(e) => {
                      setNewKey(e.target.value);
                      if (e.target.value !== '') {
                        setRemoveKey(false);
                      }
                    }}
                    placeholder={
                      hasStoredKey
                        ? __('Stored key — enter a new key to replace it', 'woo-ai-copilot')
                        : routerKeyOptional
                          ? __('Optional for this endpoint', 'woo-ai-copilot')
                          : 'sk-…'
                    }
                    aria-describedby="wac-api-key-help"
                    className="wac-mt-1"
                  />
                  <span
                    id="wac-api-key-help"
                    className="wac-field-help wac-mt-1 wac-block wac-text-xs wac-text-muted-foreground"
                  >
                    {keyLocked
                      ? __('The stored key is locked because the encryption fingerprint changed. Enter the key again to replace it.', 'woo-ai-copilot')
                      : routerKeyOptional
                        ? __('This endpoint can run without an API key. Keys are still encrypted at rest if you provide one.', 'woo-ai-copilot')
                        : __('Keys are encrypted at rest and never returned to the browser.', 'woo-ai-copilot')}
                  </span>
                  {hasStoredKey && (
                    <label className="wac-mt-2 wac-flex wac-items-center wac-gap-2 wac-text-sm">
                      <Checkbox
                        checked={removeKey}
                        onChange={(e) => {
                          setRemoveKey(e.target.checked);
                          if (e.target.checked) {
                            setNewKey('');
                          }
                        }}
                      />
                      {__('Remove the stored key on save', 'woo-ai-copilot')}
                    </label>
                  )}
                </div>
              </div>

              {provider === 'router' && (
                <div className="wac-space-y-4 wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <h3 className="wac-text-sm wac-font-semibold">
                    {__('Router connection', 'woo-ai-copilot')}
                  </h3>
                  <div className="wac-grid wac-grid-cols-1 wac-gap-4 md:wac-grid-cols-2">
                    <div>
                      <Label htmlFor="wac-router-preset">{__('Router preset', 'woo-ai-copilot')}</Label>
                      <Select
                        id="wac-router-preset"
                        value={router.preset || 'custom'}
                        onChange={(e) => updateRouterPreset(e.target.value)}
                        className="wac-mt-1"
                      >
                        {Object.keys(ROUTER_PRESETS).map((key) => (
                          <option key={key} value={key}>
                            {ROUTER_PRESETS[key].label}
                          </option>
                        ))}
                      </Select>
                    </div>

                    <div>
                      <Label htmlFor="wac-router-base-url">{__('Base URL', 'woo-ai-copilot')}</Label>
                      <Input
                        id="wac-router-base-url"
                        type="url"
                        value={router.base_url || ''}
                        onChange={(e) => updateRouter('base_url', e.target.value)}
                        placeholder="https://openrouter.ai/api/v1"
                        aria-describedby="wac-router-base-url-help"
                        className="wac-mt-1"
                      />
                      <span
                        id="wac-router-base-url-help"
                        className="wac-field-help wac-mt-1 wac-block wac-text-xs wac-text-muted-foreground"
                      >
                        {__('Include the API version path (usually /v1). Do not include /chat/completions.', 'woo-ai-copilot')}
                      </span>
                    </div>

                    <div>
                      <Label htmlFor="wac-router-pricing-input">
                        {__('Input price (USD / 1M tokens)', 'woo-ai-copilot')}
                      </Label>
                      <Input
                        id="wac-router-pricing-input"
                        type="number"
                        min="0"
                        step="0.0001"
                        value={router.pricing.input ?? 0}
                        onChange={(e) => updateRouterPricing('input', e.target.value)}
                        className="wac-mt-1"
                      />
                    </div>

                    <div>
                      <Label htmlFor="wac-router-pricing-output">
                        {__('Output price (USD / 1M tokens)', 'woo-ai-copilot')}
                      </Label>
                      <Input
                        id="wac-router-pricing-output"
                        type="number"
                        min="0"
                        step="0.0001"
                        value={router.pricing.output ?? 0}
                        onChange={(e) => updateRouterPricing('output', e.target.value)}
                        className="wac-mt-1"
                      />
                    </div>
                  </div>
                  <p className="wac-text-xs wac-text-muted-foreground">
                    {__('Pricing is optional. Leave both fields at 0 to allow calls with cost recorded as Unknown; call caps still apply, and a zero daily or monthly budget blocks unpriced calls.', 'woo-ai-copilot')}
                  </p>
                </div>
              )}

              {settings.aivmcp_available && (
                <div className="wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <label className="wac-flex wac-items-start wac-gap-2 wac-text-sm">
                    <Checkbox
                      className="wac-mt-0.5"
                      checked={Boolean(form.use_aivmcp_key)}
                      onChange={(e) => updateField('use_aivmcp_key', e.target.checked)}
                    />
                    {__('Route AI requests through AI MCP when it is compatible', 'woo-ai-copilot')}
                  </label>
                  <span className="wac-field-help wac-mt-1 wac-block wac-text-xs wac-text-muted-foreground">
                    {__('Local privacy scrubbing, response validation, and CostGuard still apply. Disable this to use the API key above instead.', 'woo-ai-copilot')}
                  </span>
                </div>
              )}
            </div>

            {/* Budgets & Limits */}
            <div
              id="wac-settings-section-budgets"
              role="tabpanel"
              aria-labelledby="wac-settings-tab-budgets"
              hidden={section !== 'budgets'}
              className="wac-space-y-6"
            >
              <div className="wac-grid wac-grid-cols-1 wac-gap-4 md:wac-grid-cols-2">
                <div>
                  <Label htmlFor="wac-daily-budget">{__('Daily budget (USD)', 'woo-ai-copilot')}</Label>
                  <Input
                    id="wac-daily-budget"
                    type="number"
                    min="0"
                    step="0.01"
                    value={form.daily_budget_usd}
                    onChange={(e) => updateField('daily_budget_usd', e.target.value)}
                    className="wac-mt-1"
                  />
                </div>
                <div>
                  <Label htmlFor="wac-monthly-budget">{__('Monthly budget (USD)', 'woo-ai-copilot')}</Label>
                  <Input
                    id="wac-monthly-budget"
                    type="number"
                    min="0"
                    step="0.01"
                    value={form.monthly_budget_usd}
                    onChange={(e) => updateField('monthly_budget_usd', e.target.value)}
                    className="wac-mt-1"
                  />
                </div>
                <div>
                  <Label htmlFor="wac-daily-calls">{__('Daily call cap', 'woo-ai-copilot')}</Label>
                  <Input
                    id="wac-daily-calls"
                    type="number"
                    min="0"
                    step="1"
                    value={form.daily_call_cap}
                    onChange={(e) => updateField('daily_call_cap', e.target.value)}
                    className="wac-mt-1"
                  />
                </div>
                <div>
                  <Label htmlFor="wac-monthly-calls">{__('Monthly call cap', 'woo-ai-copilot')}</Label>
                  <Input
                    id="wac-monthly-calls"
                    type="number"
                    min="0"
                    step="1"
                    value={form.monthly_call_cap}
                    onChange={(e) => updateField('monthly_call_cap', e.target.value)}
                    className="wac-mt-1"
                  />
                </div>
              </div>
              <p className="wac-text-xs wac-text-muted-foreground">
                {__('Calls are blocked when a budget or call cap is reached. A budget of 0 blocks paid calls for the period.', 'woo-ai-copilot')}
              </p>
            </div>

            {/* Brand Voice */}
            <div
              id="wac-settings-section-brand"
              role="tabpanel"
              aria-labelledby="wac-settings-tab-brand"
              hidden={section !== 'brand'}
              className="wac-space-y-6"
            >
              <div className="wac-grid wac-grid-cols-1 wac-gap-4 md:wac-grid-cols-2">
                {BRAND_VOICE_FIELDS.map((field) => (
                  <div key={field.key}>
                    <Label htmlFor={`wac-brand-${field.key}`}>{field.label}</Label>
                    <Input
                      id={`wac-brand-${field.key}`}
                      type="text"
                      value={(form.brand_voice && form.brand_voice[field.key]) || ''}
                      onChange={(e) => updateBrandVoice(field.key, e.target.value)}
                      className="wac-mt-1"
                    />
                    <span className="wac-field-help wac-mt-1 wac-block wac-text-xs wac-text-muted-foreground">
                      {field.help}
                    </span>
                  </div>
                ))}
              </div>
            </div>

            {/* Data & Privacy */}
            <div
              id="wac-settings-section-privacy"
              role="tabpanel"
              aria-labelledby="wac-settings-tab-privacy"
              hidden={section !== 'privacy'}
              className="wac-space-y-6"
            >
              <label className="wac-flex wac-items-start wac-gap-2 wac-text-sm">
                <Checkbox
                  className="wac-mt-0.5"
                  checked={Boolean(form.delete_data_on_uninstall)}
                  onChange={(e) => updateField('delete_data_on_uninstall', e.target.checked)}
                />
                {__('Delete all plugin data when the plugin is uninstalled', 'woo-ai-copilot')}
              </label>
              <p className="wac-field-help wac-text-xs wac-text-muted-foreground">
                {__('Customer names, emails, and addresses are never sent to AI providers. Queue, snapshot, search, and usage data are retained according to the retention policy.', 'woo-ai-copilot')}
              </p>
            </div>
          </div>

          {/* Persistent action bar across all settings sections */}
          <div className="wac-mt-8 wac-flex wac-flex-col wac-gap-3 wac-border-t wac-border-border wac-pt-4 sm:wac-flex-row sm:wac-items-center sm:wac-justify-between">
            <span className="wac-field-help wac-text-xs wac-text-muted-foreground">
              {__('Testing a connection saves the current settings first.', 'woo-ai-copilot')}
            </span>
            <div className="wac-flex wac-items-center wac-gap-2">
              <Button variant="outline" onClick={testConnection} disabled={busy}>
                {testing ? (
                  <>
                    <Loader2 className="wac-mr-2 wac-h-4 wac-w-4 wac-animate-spin" />
                    {__('Testing…', 'woo-ai-copilot')}
                  </>
                ) : (
                  __('Test Connection', 'woo-ai-copilot')
                )}
              </Button>
              <Button
                variant="primary"
                className="button-primary"
                onClick={save}
                disabled={busy}
              >
                {saving ? (
                  <>
                    <Loader2 className="wac-mr-2 wac-h-4 wac-w-4 wac-animate-spin" />
                    {__('Saving…', 'woo-ai-copilot')}
                  </>
                ) : (
                  __('Save Settings', 'woo-ai-copilot')
                )}
              </Button>
            </div>
          </div>
        </CardContent>
      </Card>

      <p className="wac-text-xs wac-text-muted-foreground">
        {sprintf(
          /* translators: %s: plugin version */
          __('WooCommerce AI Store Copilot %s', 'woo-ai-copilot'),
          settings.version || ''
        )}
      </p>
    </div>
  );
}