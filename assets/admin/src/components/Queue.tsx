import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { apiGet, apiPost, errorMessage } from '../lib/api';
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Button,
  Input,
  Select,
  Skeleton,
  Alert,
  DropdownMenu,
  DropdownMenuTrigger,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
} from '../ui';
import { Check, X, Loader2, MoreHorizontal, Copy } from 'lucide-react';

interface QueueItem {
  id: number;
  object_label: string;
  object_id: number;
  edit_url: string;
  field_name: string;
  before: unknown;
  after: unknown;
}

interface Props {
  announce: (text: string) => void;
}

const STATUSES = [
  { value: 'pending', label: __('Pending', 'woo-ai-copilot') },
  { value: 'applied', label: __('Applied', 'woo-ai-copilot') },
  { value: 'rejected', label: __('Rejected', 'woo-ai-copilot') },
  { value: 'failed', label: __('Failed', 'woo-ai-copilot') },
];

export default function Queue({ announce }: Props) {
  const [items, setItems] = useState<QueueItem[]>([]);
  const [status, setStatus] = useState('pending');
  const [page, setPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [actioning, setActioning] = useState<number | null>(null);
  const [search, setSearch] = useState('');

  const fetchItems = useCallback(() => {
    setLoading(true);
    setError('');
    apiGet<{ items: QueueItem[]; total: number }>(`/queue?status=${status}&page=${page}`)
      .then((res) => {
        setItems(res.items || []);
        setTotal(res.total || 0);
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  }, [status, page]);

  useEffect(() => {
    fetchItems();
  }, [fetchItems]);

  const handleApprove = (id: number) => {
    setActioning(id);
    apiPost('/queue/approve', { id })
      .then(() => {
        announce(__('Item approved.', 'woo-ai-copilot'));
        fetchItems();
      })
      .catch((err) => {
        announce(errorMessage(err));
      })
      .finally(() => setActioning(null));
  };

  const handleReject = (id: number) => {
    setActioning(id);
    apiPost('/queue/reject', { id, reason: '' })
      .then(() => {
        announce(__('Item rejected.', 'woo-ai-copilot'));
        fetchItems();
      })
      .catch((err) => {
        announce(errorMessage(err));
      })
      .finally(() => setActioning(null));
  };

  const copyValue = async (label: string, value: unknown) => {
    try {
      await navigator.clipboard.writeText(JSON.stringify(value, null, 2));
      announce(sprintf(__('%s copied to clipboard.', 'woo-ai-copilot'), label));
    } catch {
      announce(__('Could not copy to clipboard.', 'woo-ai-copilot'));
    }
  };

  const pages = Math.ceil(total / 20);

  const filteredItems = items.filter((item) => {
    if (!search) return true;
    const searchLower = search.toLowerCase();
    return (
      item.object_label?.toLowerCase().includes(searchLower) ||
      item.field_name?.toLowerCase().includes(searchLower)
    );
  });

  return (
    <div className="wac-space-y-6">
      <Card>
        <CardHeader>
          <div className="wac-flex wac-flex-col wac-gap-4 sm:wac-flex-row sm:wac-items-center sm:wac-justify-between">
            <CardTitle>{__('Approval Queue', 'woo-ai-copilot')}</CardTitle>
            <div className="wac-flex wac-flex-col wac-gap-2 sm:wac-flex-row">
              <Input
                placeholder={__('Search...', 'woo-ai-copilot')}
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className="wac-w-full sm:wac-w-64"
              />
              <Select
                id="wac-queue-status"
                value={status}
                onChange={(e) => {
                  setStatus(e.target.value);
                  setPage(1);
                }}
                className="wac-w-full sm:wac-w-40"
              >
                {STATUSES.map((s) => (
                  <option key={s.value} value={s.value}>
                    {s.label}
                  </option>
                ))}
              </Select>
            </div>
          </div>
        </CardHeader>
        <CardContent>
          {error && (
            <Alert variant="destructive" className="wac-mb-4">
              {error}
            </Alert>
          )}

          {loading && (
            <div className="wac-space-y-3">
              {[1, 2, 3].map((i) => (
                <Skeleton key={i} className="wac-h-16 wac-w-full" />
              ))}
            </div>
          )}

          {!loading && filteredItems.length === 0 && (
            <div className="wac-py-12 wac-text-center">
              <p className="wac-text-sm wac-text-muted-foreground">
                {__('No items found.', 'woo-ai-copilot')}
              </p>
            </div>
          )}

          {!loading && filteredItems.length > 0 && (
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
                      {__('Changes', 'woo-ai-copilot')}
                    </th>
                    <th className="wac-pb-3 wac-text-right wac-font-medium wac-text-muted-foreground">
                      {__('Actions', 'woo-ai-copilot')}
                    </th>
                  </tr>
                </thead>
                <tbody className="wac-divide-y wac-divide-border">
                  {filteredItems.map((item) => (
                    <tr key={item.id} className="wac-group">
                      <td className="wac-py-4">
                        <a
                          href={item.edit_url || '#'}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="wac-font-medium wac-text-primary hover:wac-underline"
                        >
                          {item.object_label || `#${item.object_id}`}
                        </a>
                      </td>
                      <td className="wac-py-4 wac-text-muted-foreground">{item.field_name}</td>
                      <td className="wac-py-4">
                        <div className="wac-grid wac-grid-cols-2 wac-gap-2">
                          <div>
                            <p className="wac-mb-1 wac-text-xs wac-font-medium wac-text-muted-foreground">
                              {__('Before', 'woo-ai-copilot')}
                            </p>
                            <pre className="wac-rounded wac-bg-muted wac-p-2 wac-text-xs wac-overflow-x-auto">
                              {JSON.stringify(item.before, null, 2)}
                            </pre>
                          </div>
                          <div>
                            <p className="wac-mb-1 wac-text-xs wac-font-medium wac-text-muted-foreground">
                              {__('After', 'woo-ai-copilot')}
                            </p>
                            <pre className="wac-rounded wac-bg-muted wac-p-2 wac-text-xs wac-overflow-x-auto">
                              {JSON.stringify(item.after, null, 2)}
                            </pre>
                          </div>
                        </div>
                      </td>
                      <td className="wac-py-4 wac-text-right">
                        <div className="wac-flex wac-items-center wac-justify-end wac-gap-2">
                          {status === 'pending' && (
                            <>
                              <Button
                                size="sm"
                                variant="primary"
                                onClick={() => handleApprove(item.id)}
                                disabled={actioning === item.id}
                              >
                                {actioning === item.id ? (
                                  <Loader2 className="wac-mr-1 wac-h-3 wac-w-3 wac-animate-spin" />
                                ) : (
                                  <Check className="wac-mr-1 wac-h-3 wac-w-3" />
                                )}
                                {__('Approve', 'woo-ai-copilot')}
                              </Button>
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => handleReject(item.id)}
                                disabled={actioning === item.id}
                              >
                                <X className="wac-mr-1 wac-h-3 wac-w-3" />
                                {__('Reject', 'woo-ai-copilot')}
                              </Button>
                            </>
                          )}
                          <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                              <Button
                                size="icon"
                                variant="ghost"
                                aria-label={__('More actions', 'woo-ai-copilot')}
                              >
                                <MoreHorizontal className="wac-h-4 wac-w-4" />
                              </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                              <DropdownMenuLabel>{__('Copy value', 'woo-ai-copilot')}</DropdownMenuLabel>
                              <DropdownMenuItem onSelect={() => copyValue(__('Before value', 'woo-ai-copilot'), item.before)}>
                                <Copy className="wac-mr-2 wac-h-4 wac-w-4" />
                                {__('Before value', 'woo-ai-copilot')}
                              </DropdownMenuItem>
                              <DropdownMenuSeparator />
                              <DropdownMenuItem onSelect={() => copyValue(__('After value', 'woo-ai-copilot'), item.after)}>
                                <Copy className="wac-mr-2 wac-h-4 wac-w-4" />
                                {__('After value', 'woo-ai-copilot')}
                              </DropdownMenuItem>
                            </DropdownMenuContent>
                          </DropdownMenu>
                        </div>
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
    </div>
  );
}