import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { apiGet, apiPost, errorMessage } from '../lib/api';
import { Card, CardContent, CardHeader, CardTitle, Button, Skeleton, Alert } from '../ui';
import { AlertCircle, PackageSearch, Loader2 } from 'lucide-react';

interface CatalogAudit {
  scanned: number;
  total: number;
  issues: Record<string, number>;
}

interface Props {
  announce: (text: string) => void;
  setTab: (tab: string) => void;
}

export default function Catalog({ announce, setTab }: Props) {
  const [audit, setAudit] = useState<CatalogAudit | null>(null);
  const [loading, setLoading] = useState(false);
  const [scanning, setScanning] = useState(false);
  const [error, setError] = useState('');

  const fetchAudit = () => {
    setLoading(true);
    apiGet<CatalogAudit>('/catalog/audit')
      .then((res) => {
        setAudit(res);
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  };

  const startScan = () => {
    setScanning(true);
    setError('');
    apiPost('/catalog/scan')
      .then(() => {
        announce(__('Catalog scan started.', 'woo-ai-copilot'));
        setTimeout(fetchAudit, 2000);
      })
      .catch((err) => {
        setError(errorMessage(err));
      })
      .finally(() => setScanning(false));
  };

  useEffect(() => {
    fetchAudit();
  }, []);

  if (loading && !audit) {
    return (
      <Card>
        <CardContent className="wac-py-12">
          <div className="wac-space-y-3">
            <Skeleton className="wac-h-6 wac-w-48" />
            <Skeleton className="wac-h-4 wac-w-full" />
            <Skeleton className="wac-h-4 wac-w-3/4" />
          </div>
        </CardContent>
      </Card>
    );
  }

  if (error && !audit) {
    return (
      <Alert variant="destructive">
        <AlertCircle className="wac-mr-2 wac-h-4 wac-w-4" />
        {error}
      </Alert>
    );
  }

  const issues = audit?.issues || {};
  const totalIssues = Object.values(issues).reduce((a, b) => a + b, 0);

  return (
    <div className="wac-space-y-6">
      <Card>
        <CardHeader>
          <div className="wac-flex wac-items-center wac-gap-3">
            <div className="wac-flex wac-h-10 wac-w-10 wac-items-center wac-justify-center wac-rounded-lg wac-bg-primary-soft">
              <PackageSearch className="wac-h-5 wac-w-5 wac-text-primary-soft-foreground" />
            </div>
            <CardTitle>{__('Catalog Health', 'woo-ai-copilot')}</CardTitle>
          </div>
        </CardHeader>
        <CardContent>
          {audit ? (
            <div className="wac-space-y-6">
              <div className="wac-grid wac-grid-cols-2 wac-gap-4 sm:wac-grid-cols-3">
                <div className="wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <p className="wac-text-sm wac-text-muted-foreground">{__('Scanned', 'woo-ai-copilot')}</p>
                  <p className="wac-mt-1 wac-text-2xl wac-font-bold">
                    {audit.scanned} / {audit.total}
                  </p>
                </div>
                <div className="wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <p className="wac-text-sm wac-text-muted-foreground">{__('Total Issues', 'woo-ai-copilot')}</p>
                  <p className="wac-mt-1 wac-text-2xl wac-font-bold">{totalIssues}</p>
                </div>
              </div>

              {totalIssues > 0 && (
                <div className="wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <h3 className="wac-mb-3 wac-text-sm wac-font-medium">{__('Issues by Type', 'woo-ai-copilot')}</h3>
                  <ul className="wac-space-y-2">
                    {Object.entries(issues).map(([key, count]) => (
                      count > 0 && (
                        <li key={key} className="wac-flex wac-items-center wac-justify-between wac-text-sm">
                          <span className="wac-text-muted-foreground">{key.replace(/_/g, ' ')}</span>
                          <span className="wac-font-semibold">{count}</span>
                        </li>
                      )
                    ))}
                  </ul>
                </div>
              )}

              <div className="wac-flex wac-items-center wac-gap-2">
                <Button onClick={startScan} disabled={scanning} variant="outline">
                  {scanning ? (
                    <>
                      <Loader2 className="wac-mr-2 wac-h-4 wac-w-4 wac-animate-spin" />
                      {__('Scanning…', 'woo-ai-copilot')}
                    </>
                  ) : (
                    __('Start Full Scan', 'woo-ai-copilot')
                  )}
                </Button>
                {totalIssues > 0 && (
                  <Button onClick={() => setTab('queue')} variant="primary">
                    {__('View Pending Fixes', 'woo-ai-copilot')}
                  </Button>
                )}
              </div>
            </div>
          ) : (
            <div className="wac-py-12 wac-text-center">
              <p className="wac-text-sm wac-text-muted-foreground">
                {__('No audit data available yet.', 'woo-ai-copilot')}
              </p>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}