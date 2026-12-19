/**
 * TypeScript types for the wacAdmin global object localized by PHP.
 * See src/Admin/AdminMenu.php::enqueue().
 */

export interface RouterPreset {
  label: string;
  base_url: string;
  model_placeholder: string;
  key_required: boolean;
}

export interface RouterPricing {
  input: number;
  output: number;
}

export interface RouterSettings {
  preset: string;
  base_url: string;
  pricing: RouterPricing;
}

export interface BrandVoice {
  tone?: string;
  audience?: string;
  style?: string;
  banned_words?: string;
  language?: string;
}

export interface PublicSettings {
  provider: string;
  models: Record<string, string>;
  api_keys: Record<string, boolean>;
  api_keys_locked: Record<string, boolean>;
  use_aivmcp_key: boolean;
  aivmcp_available: boolean;
  daily_call_cap: number;
  monthly_call_cap: number;
  daily_budget_usd: number;
  monthly_budget_usd: number;
  brand_voice: BrandVoice;
  router: RouterSettings;
  delete_data_on_uninstall: boolean;
  encryption_available: boolean;
  version: string;
}

export interface IntegrationStatus {
  status: 'compatible' | 'incompatible' | 'unknown';
  detail: string;
}

export interface WacAdminUser {
  id: number;
  canManage: boolean;
}

export interface WacAdminGlobal {
  restUrl: string;
  nonce: string;
  pluginUrl: string;
  adminUrl: string;
  version: string;
  settings: PublicSettings;
  routerPresets: Record<string, RouterPreset>;
  integration: IntegrationStatus;
  user: WacAdminUser;
}

declare global {
  interface Window {
    wacAdmin: WacAdminGlobal;
  }
}
