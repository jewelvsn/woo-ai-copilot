import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { apiGet, apiPost, errorMessage } from '../lib/api';
import { Card, CardContent, CardHeader, CardTitle, Badge, Button, Alert, Skeleton } from '../ui';
import { Zap, Play, Pause, Loader2, AlertTriangle } from 'lucide-react';

interface AutoPilotStatus {
  enabled: boolean;
  paused: boolean;
  frequency: string;
  warnings?: Array<{ message: string }>;
}

interface Props {
  announce: (text: string) => void;
}

export default function AutoPilot({ announce }: Props) {
  const [status, setStatus] = useState<AutoPilotStatus | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [running, setRunning] = useState(false);

  const fetchStatus = () => {
    apiGet<AutoPilotStatus>('/autopilot/status')
      .then((res) => {
        setStatus(res);
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  };

  useEffect(() => {
    fetchStatus();
  }, []);

  const togglePause = () => {
    const action = status?.paused ? '/autopilot/resume' : '/autopilot/pause';
    apiPost(action)
      .then(() => {
        announce(status?.paused ? __('Auto-Pilot resumed.', 'woo-ai-copilot') : __('Auto-Pilot paused.', 'woo-ai-copilot'));
        fetchStatus();
      })
      .catch((err) => announce(errorMessage(err)));
  };

  const runNow = (task: string) => {
    setRunning(true);
    apiPost('/autopilot/run-now', { task })
      .then(() => {
        announce(__('Task started.', 'woo-ai-copilot'));
        setTimeout(fetchStatus, 3000);
      })
      .catch((err) => announce(errorMessage(err)))
      .finally(() => setRunning(false));
  };

  if (loading) {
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

  if (error) {
    return (
      <Alert variant="destructive">
        <AlertTriangle className="wac-mr-2 wac-h-4 wac-w-4" />
        {error}
      </Alert>
    );
  }

  if (!status) {
    return null;
  }

  return (
    <div className="wac-space-y-6">
      <Card>
        <CardHeader>
          <div className="wac-flex wac-items-center wac-gap-3">
            <div className="wac-flex wac-h-10 wac-w-10 wac-items-center wac-justify-center wac-rounded-lg wac-bg-primary-soft">
              <Zap className="wac-h-5 wac-w-5 wac-text-primary-soft-foreground" />
            </div>
            <CardTitle>{__('Auto-Pilot Control', 'woo-ai-copilot')}</CardTitle>
          </div>
        </CardHeader>
        <CardContent>
          <div className="wac-space-y-6">
            <div className="wac-flex wac-items-center wac-gap-3">
              <Badge variant={status.enabled ? 'success' : 'destructive'}>
                {status.enabled ? __('Enabled', 'woo-ai-copilot') : __('Disabled', 'woo-ai-copilot')}
              </Badge>
              {status.paused && (
                <Badge variant="warning">{__('Paused', 'woo-ai-copilot')}</Badge>
              )}
            </div>

            <div className="wac-rounded-lg wac-border wac-border-border wac-p-4">
              <p className="wac-text-sm wac-text-muted-foreground">{__('Frequency', 'woo-ai-copilot')}</p>
              <p className="wac-mt-1 wac-font-medium">{status.frequency}</p>
            </div>

            <Button onClick={togglePause} variant="outline">
              {status.paused ? (
                <>
                  <Play className="wac-mr-2 wac-h-4 wac-w-4" />
                  {__('Resume', 'woo-ai-copilot')}
                </>
              ) : (
                <>
                  <Pause className="wac-mr-2 wac-h-4 wac-w-4" />
                  {__('Pause', 'woo-ai-copilot')}
                </>
              )}
            </Button>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{__('Manual Tasks', 'woo-ai-copilot')}</CardTitle>
        </CardHeader>
        <CardContent>
          <div className="wac-flex wac-flex-wrap wac-items-center wac-gap-2">
            <Button onClick={() => runNow('daily_briefing')} disabled={running} variant="outline">
              {running ? (
                <>
                  <Loader2 className="wac-mr-2 wac-h-4 wac-w-4 wac-animate-spin" />
                  {__('Running…', 'woo-ai-copilot')}
                </>
              ) : (
                __('Run Daily Briefing', 'woo-ai-copilot')
              )}
            </Button>
            <Button onClick={() => runNow('catalog_backfill')} disabled={running} variant="outline">
              {__('Run Catalog Backfill', 'woo-ai-copilot')}
            </Button>
            <Button onClick={() => runNow('zero_search_digest')} disabled={running} variant="outline">
              {__('Analyze Zero Searches', 'woo-ai-copilot')}
            </Button>
          </div>
        </CardContent>
      </Card>

      {status.warnings && status.warnings.length > 0 && (
        <Alert variant="warning">
          <AlertTriangle className="wac-mr-2 wac-h-4 wac-w-4" />
          <div>
            <h3 className="wac-font-semibold">{__('Warnings', 'woo-ai-copilot')}</h3>
            <ul className="wac-mt-2 wac-list-inside wac-list-disc wac-space-y-1 wac-text-sm">
              {status.warnings.map((w, i) => (
                <li key={i}>{w.message}</li>
              ))}
            </ul>
          </div>
        </Alert>
      )}
    </div>
  );
}