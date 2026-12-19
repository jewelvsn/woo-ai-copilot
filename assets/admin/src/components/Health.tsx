import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { apiGet, errorMessage } from '../lib/api';
import { Card, CardContent, CardHeader, CardTitle, Badge, Skeleton, Alert } from '../ui';
import { Activity, CheckCircle2, XCircle, AlertCircle } from 'lucide-react';

interface HealthCheck {
  label: string;
  ok: boolean;
  detail: string;
}

interface FailedJob {
  id: number;
  job_type: string;
  last_error: string;
}

interface HealthData {
  healthy: boolean;
  plugin: string;
  checks: Record<string, HealthCheck>;
  failed_jobs?: FailedJob[];
}

interface Props {
  announce: (text: string) => void;
}

export default function Health({ announce }: Props) {
  const [health, setHealth] = useState<HealthData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchHealth = () => {
    apiGet<HealthData>('/health')
      .then((res) => {
        setHealth(res);
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  };

  useEffect(() => {
    fetchHealth();
  }, []);

  if (loading) {
    return (
      <div className="wac-space-y-6">
        <Card>
          <CardContent className="wac-py-12">
            <div className="wac-space-y-3">
              <Skeleton className="wac-h-6 wac-w-48" />
              <Skeleton className="wac-h-4 wac-w-full" />
            </div>
          </CardContent>
        </Card>
        <Card>
          <CardContent className="wac-py-12">
            <div className="wac-space-y-3">
              {[1, 2, 3].map((i) => (
                <Skeleton key={i} className="wac-h-12 wac-w-full" />
              ))}
            </div>
          </CardContent>
        </Card>
      </div>
    );
  }

  if (error) {
    return (
      <Alert variant="destructive">
        <AlertCircle className="wac-mr-2 wac-h-4 wac-w-4" />
        {error}
      </Alert>
    );
  }

  if (!health) {
    return null;
  }

  return (
    <div className="wac-space-y-6">
      <Card>
        <CardHeader>
          <div className="wac-flex wac-items-center wac-justify-between">
            <div className="wac-flex wac-items-center wac-gap-3">
              <div className="wac-flex wac-h-10 wac-w-10 wac-items-center wac-justify-center wac-rounded-lg wac-bg-primary-soft">
                <Activity className="wac-h-5 wac-w-5 wac-text-primary-soft-foreground" />
              </div>
              <CardTitle>{__('System Status', 'woo-ai-copilot')}</CardTitle>
            </div>
            <Badge variant={health.healthy ? 'success' : 'destructive'}>
              {health.healthy ? __('Healthy', 'woo-ai-copilot') : __('Issues Detected', 'woo-ai-copilot')}
            </Badge>
          </div>
        </CardHeader>
        <CardContent>
          <div className="wac-flex wac-items-center wac-gap-2 wac-text-sm wac-text-muted-foreground">
            <span>{__('Plugin Version:', 'woo-ai-copilot')}</span>
            <span className="wac-font-medium wac-text-foreground">{health.plugin}</span>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{__('Checks', 'woo-ai-copilot')}</CardTitle>
        </CardHeader>
        <CardContent>
          <div className="wac-overflow-x-auto">
            <table className="wac-table wac-w-full wac-text-sm">
              <thead>
                <tr className="wac-border-b wac-border-border">
                  <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                    {__('Component', 'woo-ai-copilot')}
                  </th>
                  <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                    {__('Status', 'woo-ai-copilot')}
                  </th>
                  <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                    {__('Detail', 'woo-ai-copilot')}
                  </th>
                </tr>
              </thead>
              <tbody className="wac-divide-y wac-divide-border">
                {Object.entries(health.checks || {}).map(([key, check]) => (
                  <tr key={key}>
                    <td className="wac-py-4 wac-font-medium">{check.label}</td>
                    <td className="wac-py-4">
                      <Badge variant={check.ok ? 'success' : 'destructive'}>
                        <span className="wac-flex wac-items-center wac-gap-1">
                          {check.ok ? (
                            <CheckCircle2 className="wac-h-3 wac-w-3" />
                          ) : (
                            <XCircle className="wac-h-3 wac-w-3" />
                          )}
                          {check.ok ? __('OK', 'woo-ai-copilot') : __('Fail', 'woo-ai-copilot')}
                        </span>
                      </Badge>
                    </td>
                    <td className="wac-py-4 wac-text-muted-foreground">{check.detail}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </CardContent>
      </Card>

      {health.failed_jobs && health.failed_jobs.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle>{__('Recent Failed Jobs', 'woo-ai-copilot')}</CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="wac-space-y-3">
              {health.failed_jobs.map((job) => (
                <li key={job.id} className="wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <div className="wac-flex wac-items-start wac-gap-2">
                    <AlertCircle className="wac-mt-0.5 wac-h-4 wac-w-4 wac-flex-shrink-0 wac-text-destructive" />
                    <div className="wac-flex-1">
                      <p className="wac-font-medium">{job.job_type}</p>
                      <p className="wac-mt-1 wac-text-sm wac-text-muted-foreground">{job.last_error}</p>
                    </div>
                  </div>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
    </div>
  );
}