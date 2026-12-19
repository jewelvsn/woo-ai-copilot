import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { apiGet, apiPost, errorMessage } from '../lib/api';
import { Card, CardContent, CardHeader, CardTitle, Button, Skeleton, Alert, ConfirmDialog } from '../ui';
import { RotateCcw, Loader2 } from 'lucide-react';

interface UndoItem {
  id: number;
  object_label: string;
  object_id: number;
  field_name: string;
  before: { value: unknown } | unknown;
  applied: { value: unknown } | unknown;
  created_at: string;
  days_remaining: number | null;
}

interface Props {
  announce: (text: string) => void;
}

export default function Undo({ announce }: Props) {
  const [items, setItems] = useState<UndoItem[]>([]);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [rollingBack, setRollingBack] = useState<number | null>(null);
  const [confirmItem, setConfirmItem] = useState<UndoItem | null>(null);

  const fetchItems = useCallback(() => {
    setLoading(true);
    setError('');
    apiGet<{ items: UndoItem[]; total: number }>(`/snapshots?status=active&page=${page}`)
      .then((res) => {
        setItems(res.items || []);
        setTotal(res.total || 0);
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  }, [page]);

  useEffect(() => {
    fetchItems();
  }, [fetchItems]);

  const valueOf = (wrapper: { value: unknown } | unknown): unknown => {
    if (wrapper && typeof wrapper === 'object' && 'value' in wrapper) {
      return (wrapper as { value: unknown }).value;
    }
    return wrapper;
  };

  const rollback = (item: UndoItem) => {
    setRollingBack(item.id);
    setError('');

    apiPost<{ restored: number }>('/snapshots/rollback', { id: item.id })
      .then((res) => {
        announce(
          sprintf(
            __('Restored %d value(s).', 'woo-ai-copilot'),
            Number(res.restored) || 1
          )
        );
        fetchItems();
      })
      .catch((err) => {
        setError(errorMessage(err));
      })
      .finally(() => {
        setRollingBack(null);
        setConfirmItem(null);
      });
  };

  const pages = Math.ceil(total / 20);

  if (loading && items.length === 0) {
    return (
      <Card>
        <CardContent className="wac-py-12">
          <div className="wac-space-y-3">
            {[1, 2, 3].map((i) => (
              <Skeleton key={i} className="wac-h-16 wac-w-full" />
            ))}
          </div>
        </CardContent>
      </Card>
    );
  }

  return (
    <div className="wac-space-y-6">
      <Card>
        <CardHeader>
          <CardTitle>{__('Undo Applied Changes', 'woo-ai-copilot')}</CardTitle>
          <p className="wac-text-sm wac-text-muted-foreground">
            {__('Every approved change stores the previous value. Snapshots expire after the configured retention period (30 days by default).', 'woo-ai-copilot')}
          </p>
        </CardHeader>
        <CardContent>
          {error && (
            <Alert variant="destructive" className="wac-mb-4">
              {error}
            </Alert>
          )}

          {items.length === 0 ? (
            <div className="wac-py-12 wac-text-center">
              <p className="wac-text-sm wac-text-muted-foreground">
                {__('No undoable changes yet.', 'woo-ai-copilot')}
              </p>
            </div>
          ) : (
            <div className="wac-overflow-x-auto">
              <table className="wac-table wac-w-full wac-text-sm">
                <thead>
                  <tr className="wac-border-b wac-border-border">
                    <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                      {__('Object', 'woo-ai-copilot')}
                    </th>
                    <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                      {__('Field', 'woo-ai-copilot')}
                    </th>
                    <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                      {__('Current snapshot', 'woo-ai-copilot')}
                    </th>
                    <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                      {__('Applied', 'woo-ai-copilot')}
                    </th>
                    <th className="wac-pb-3 wac-text-left wac-font-medium wac-text-muted-foreground">
                      {__('Expires', 'woo-ai-copilot')}
                    </th>
                    <th className="wac-pb-3 wac-text-right wac-font-medium wac-text-muted-foreground">
                      {__('Actions', 'woo-ai-copilot')}
                    </th>
                  </tr>
                </thead>
                <tbody className="wac-divide-y wac-divide-border">
                  {items.map((item) => (
                    <tr key={item.id}>
                      <td className="wac-py-4 wac-font-medium">
                        {item.object_label || `#${item.object_id}`}
                      </td>
                      <td className="wac-py-4 wac-text-muted-foreground">{item.field_name}</td>
                      <td className="wac-py-4">
                        <pre className="wac-rounded wac-bg-muted wac-p-2 wac-text-xs wac-overflow-x-auto wac-max-w-xs">
                          {JSON.stringify(valueOf(item.before), null, 2)}
                        </pre>
                      </td>
                      <td className="wac-py-4">
                        <pre className="wac-rounded wac-bg-muted wac-p-2 wac-text-xs wac-overflow-x-auto wac-max-w-xs">
                          {JSON.stringify(valueOf(item.applied), null, 2)}
                        </pre>
                      </td>
                      <td className="wac-py-4 wac-text-sm wac-text-muted-foreground">
                        {item.days_remaining === null || item.days_remaining === undefined
                          ? '—'
                          : sprintf(
                              __('%d day(s) left', 'woo-ai-copilot'),
                              item.days_remaining
                            )}
                      </td>
                      <td className="wac-py-4 wac-text-right">
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => setConfirmItem(item)}
                          disabled={rollingBack === item.id}
                        >
                          {rollingBack === item.id ? (
                            <>
                              <Loader2 className="wac-mr-1 wac-h-3 wac-w-3 wac-animate-spin" />
                              {__('Rolling back…', 'woo-ai-copilot')}
                            </>
                          ) : (
                            <>
                              <RotateCcw className="wac-mr-1 wac-h-3 wac-w-3" />
                              {__('Roll back', 'woo-ai-copilot')}
                            </>
                          )}
                        </Button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {pages > 1 && (
            <div className="wac-mt-6 wac-flex wac-items-center wac-justify-between wac-border-t wac-border-border wac-pt-4">
              <p className="wac-text-sm wac-text-muted-foreground">
                {__('Page', 'woo-ai-copilot')} {page} {__('of', 'woo-ai-copilot')} {pages}
              </p>
              <div className="wac-flex wac-items-center wac-gap-2">
                <Button
                  size="sm"
                  variant="outline"
                  disabled={page <= 1}
                  onClick={() => setPage(page - 1)}
                >
                  {__('Previous', 'woo-ai-copilot')}
                </Button>
                <Button
                  size="sm"
                  variant="outline"
                  disabled={page >= pages}
                  onClick={() => setPage(page + 1)}
                >
                  {__('Next', 'woo-ai-copilot')}
                </Button>
              </div>
            </div>
          )}
        </CardContent>
      </Card>

      <ConfirmDialog
        open={confirmItem !== null}
        onOpenChange={(open) => {
          if (!open) {
            setConfirmItem(null);
          }
        }}
        title={__('Confirm Rollback', 'woo-ai-copilot')}
        description={
          confirmItem
            ? sprintf(
                __('Roll back "%1$s" to the value captured on %2$s? This overwrites the current value.', 'woo-ai-copilot'),
                confirmItem.object_label || `#${confirmItem.object_id}`,
                confirmItem.created_at || ''
              )
            : ''
        }
        confirmLabel={__('Roll back', 'woo-ai-copilot')}
        cancelLabel={__('Cancel', 'woo-ai-copilot')}
        onConfirm={() => {
          if (confirmItem) {
            rollback(confirmItem);
          }
        }}
        busy={rollingBack !== null}
        destructive
      />
    </div>
  );
}