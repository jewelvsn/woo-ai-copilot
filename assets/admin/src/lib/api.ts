import apiFetch from '@wordpress/api-fetch';

const config = window.wacAdmin || {};

if (config.nonce) {
  apiFetch.use(apiFetch.createNonceMiddleware(config.nonce));
}

export function apiGet<T = unknown>(path: string): Promise<T> {
  return apiFetch({ path: `/wac-admin/v1${path}` });
}

export function apiPost<T = unknown>(path: string, data: unknown = {}): Promise<T> {
  return apiFetch({
    path: `/wac-admin/v1${path}`,
    method: 'POST',
    data,
  });
}

export function errorMessage(error: unknown): string {
  if (!error) {
    return 'Unknown error.';
  }
  if (typeof error === 'string') {
    return error;
  }
  if (error instanceof Error) {
    return error.message;
  }
  if (typeof error === 'object' && error !== null) {
    const e = error as { message?: string; code?: string };
    return e.message || e.code || 'Request failed.';
  }
  return 'Request failed.';
}

export function errorCode(error: unknown): string {
  if (error && typeof error === 'object' && 'code' in error) {
    return String((error as { code: unknown }).code || '');
  }
  return '';
}

export function errorData(error: unknown): unknown {
  if (error && typeof error === 'object' && 'data' in error) {
    return (error as { data: unknown }).data;
  }
  return null;
}

export function adminUrl(path: string): string {
  const base = config.adminUrl || '/wp-admin/';
  return `${base.replace(/\/$/, '')}/${path.replace(/^\//, '')}`;
}
