import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { apiGet, errorMessage } from '../lib/api';
import { Card, CardContent, CardHeader, CardTitle, Badge, Progress, Button, Skeleton, TooltipProvider, SimpleTooltip } from '../ui';
import { AlertCircle, CheckCircle2, Clock, RefreshCw } from 'lucide-react';

interface DashboardData {
  usage: {
    today_cost_usd: number;
    daily_budget_usd: number;
    month_cost_usd: number;
    monthly_budget_usd: number;
    today_calls: number;
    daily_call_cap: number;
  };
  queue: {
    pending: number;
    applied: number;
    rejected: number;
  };
  integration: {
    status: string;
    detail: string;
  };
}

interface Props {
  announce: (text: string) => void;
  setTab: (tab: string) => void;
}

export default function Dashboard({ announce, setTab }: Props) {
  const [data, setData] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchDashboard = () => {
    setLoading(true);
    setError('');
    apiGet<DashboardData>('/dashboard')
      .then((res) => {
        setData(res);
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  };

  useEffect(() => {
    fetchDashboard();
  }, []);

  if (loading) {
    return (
      <div className="wac-grid wac-grid-cols-1 wac-gap-6 md:wac-grid-cols-2 lg:wac-grid-cols-3">
        {[1, 2, 3].map((i) => (
          <Card key={i}>
            <CardHeader>
              <Skeleton className="wac-h-6 wac-w-32" />
            </CardHeader>
            <CardContent className="wac-space-y-4">
              <Skeleton className="wac-h-4 wac-w-full" />
              <Skeleton className="wac-h-4 wac-w-3/4" />
            </CardContent>
          </Card>
        ))}
      </div>
    );
  }

  if (error) {
    return (
      <div className="wac-rounded-lg wac-border wac-border-destructive-border wac-bg-destructive-soft wac-p-6 wac-text-center">
        <AlertCircle className="wac-mx-auto wac-h-12 wac-w-12 wac-text-destructive" />
        <h3 className="wac-mt-4 wac-text-lg wac-font-semibold">{__('Error loading dashboard', 'woo-ai-copilot')}</h3>
        <p className="wac-mt-2 wac-text-sm wac-text-muted-foreground">{error}</p>
        <Button onClick={fetchDashboard} variant="outline" className="wac-mt-4">
          {__('Retry', 'woo-ai-copilot')}
        </Button>
      </div>
    );
  }

  if (!data) {
    return null;
  }

  const usage = data.usage || { today_cost_usd: 0, daily_budget_usd: 5, month_cost_usd: 0, monthly_budget_usd: 50, today_calls: 0, daily_call_cap: 100 };
  const queue = data.queue || { pending: 0, applied: 0, rejected: 0 };
  const integration = data.integration || { status: 'unknown', detail: '' };

  const dailySpendPct = usage.daily_budget_usd > 0 ? (usage.today_cost_usd / usage.daily_budget_usd) * 100 : 0;
  const monthlySpendPct = usage.monthly_budget_usd > 0 ? (usage.month_cost_usd / usage.monthly_budget_usd) * 100 : 0;
  const dailyCallsPct = usage.daily_call_cap > 0 ? (usage.today_calls / usage.daily_call_cap) * 100 : 0;

  return (
    <TooltipProvider>
      <div className="wac-space-y-6">
        <div className="wac-flex wac-items-center wac-justify-between">
          <h2 className="wac-text-xl wac-font-semibold">{__('Dashboard', 'woo-ai-copilot')}</h2>
          <SimpleTooltip label={__('Refresh dashboard', 'woo-ai-copilot')}>
            <Button
              size="icon"
              variant="outline"
              onClick={fetchDashboard}
              aria-label={__('Refresh dashboard', 'woo-ai-copilot')}
            >
              <RefreshCw className="wac-h-4 wac-w-4" />
            </Button>
          </SimpleTooltip>
        </div>

        <div className="wac-grid wac-grid-cols-1 wac-gap-6 md:wac-grid-cols-2 lg:wac-grid-cols-3">
        <Card>
          <CardHeader>
            <CardTitle>{__('AI Usage & Budget', 'woo-ai-copilot')}</CardTitle>
          </CardHeader>
          <CardContent className="wac-space-y-6">
            <div className="wac-space-y-2">
              <div className="wac-flex wac-items-center wac-justify-between wac-text-sm">
                <span className="wac-font-medium">{__('Daily Spend', 'woo-ai-copilot')}</span>
                <span className="wac-text-muted-foreground">
                  ${usage.today_cost_usd.toFixed(2)} / ${usage.daily_budget_usd}
                </span>
              </div>
              <Progress value={dailySpendPct} />
            </div>
            <div className="wac-space-y-2">
              <div className="wac-flex wac-items-center wac-justify-between wac-text-sm">
                <span className="wac-font-medium">{__('Monthly Spend', 'woo-ai-copilot')}</span>
                <span className="wac-text-muted-foreground">
                  ${usage.month_cost_usd.toFixed(2)} / ${usage.monthly_budget_usd}
                </span>
              </div>
              <Progress value={monthlySpendPct} />
            </div>
            <div className="wac-space-y-2">
              <div className="wac-flex wac-items-center wac-justify-between wac-text-sm">
                <span className="wac-font-medium">{__('Daily Calls', 'woo-ai-copilot')}</span>
                <span className="wac-text-muted-foreground">
                  {usage.today_calls} / {usage.daily_call_cap}
                </span>
              </div>
              <Progress value={dailyCallsPct} />
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{__('Queue Status', 'woo-ai-copilot')}</CardTitle>
          </CardHeader>
          <CardContent className="wac-space-y-4">
            <div className="wac-flex wac-items-center wac-justify-between">
              <div className="wac-flex wac-items-center wac-gap-2">
                <Clock className="wac-h-4 wac-w-4 wac-text-muted-foreground" />
                <span className="wac-text-sm">{__('Pending approvals', 'woo-ai-copilot')}</span>
              </div>
              <div className="wac-flex wac-items-center wac-gap-2">
                <span className="wac-text-2xl wac-font-bold">{queue.pending}</span>
                {queue.pending > 0 && (
                  <Button size="sm" variant="outline" onClick={() => setTab('queue')}>
                    {__('Review', 'woo-ai-copilot')}
                  </Button>
                )}
              </div>
            </div>
            <div className="wac-flex wac-items-center wac-justify-between">
              <div className="wac-flex wac-items-center wac-gap-2">
                <CheckCircle2 className="wac-h-4 wac-w-4 wac-text-success" />
                <span className="wac-text-sm">{__('Applied today', 'woo-ai-copilot')}</span>
              </div>
              <span className="wac-text-2xl wac-font-bold">{queue.applied}</span>
            </div>
            <div className="wac-flex wac-items-center wac-justify-between">
              <span className="wac-text-sm">{__('Rejected today', 'woo-ai-copilot')}</span>
              <span className="wac-text-2xl wac-font-bold">{queue.rejected}</span>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{__('Integration', 'woo-ai-copilot')}</CardTitle>
          </CardHeader>
          <CardContent className="wac-space-y-4">
            <div>
              <Badge
                variant={integration.status === 'compatible' ? 'success' : integration.status === 'incompatible' ? 'destructive' : 'secondary'}
              >
                {integration.status || 'unknown'}
              </Badge>
            </div>
            {integration.detail && (
              <p className="wac-text-sm wac-text-muted-foreground">{integration.detail}</p>
            )}
          </CardContent>
        </Card>
        </div>
      </div>
    </TooltipProvider>
  );
}