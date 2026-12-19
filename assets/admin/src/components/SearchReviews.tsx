import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { apiGet, apiPost, errorMessage } from '../lib/api';
import { Card, CardContent, CardHeader, CardTitle, Badge, Button, Skeleton, Alert } from '../ui';
import { Search as SearchIcon, MessageSquare, AlertCircle, Loader2 } from 'lucide-react';

interface Search {
  id: number;
  query_term: string;
  hit_count: number;
  suggestion?: {
    explanation: string;
  };
}

interface Review {
  id: number;
  product_name: string;
  rating: number;
  content: string;
}

interface Props {
  announce: (text: string) => void;
}

export default function SearchReviews({ announce }: Props) {
  const [searches, setSearches] = useState<Search[]>([]);
  const [reviews, setReviews] = useState<Review[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [suggestingId, setSuggestingId] = useState<number | null>(null);
  const [draftingId, setDraftingId] = useState<number | null>(null);

  const fetchData = () => {
    setLoading(true);
    Promise.all([
      apiGet<Search[]>('/searches/zero-results?limit=10'),
      apiGet<{ items: Review[] }>('/reviews/pending?per_page=5'),
    ])
      .then(([s, r]) => {
        setSearches(s || []);
        setReviews(r?.items || []);
        setLoading(false);
      })
      .catch((err) => {
        setError(errorMessage(err));
        setLoading(false);
      });
  };

  useEffect(() => {
    fetchData();
  }, []);

  const suggestFix = (id: number) => {
    setSuggestingId(id);
    apiPost('/searches/suggest-fix', { id })
      .then(() => {
        announce(__('Suggestion generated.', 'woo-ai-copilot'));
        fetchData();
      })
      .catch((err) => announce(errorMessage(err)))
      .finally(() => setSuggestingId(null));
  };

  const draftReply = (reviewId: number) => {
    setDraftingId(reviewId);
    apiPost('/reviews/draft-reply', { review_id: reviewId })
      .then(() => {
        announce(__('Reply drafted and queued for approval.', 'woo-ai-copilot'));
        fetchData();
      })
      .catch((err) => announce(errorMessage(err)))
      .finally(() => setDraftingId(null));
  };

  if (loading) {
    return (
      <div className="wac-grid wac-grid-cols-1 wac-gap-6 lg:wac-grid-cols-2">
        {[1, 2].map((i) => (
          <Card key={i}>
            <CardContent className="wac-py-12">
              <div className="wac-space-y-3">
                <Skeleton className="wac-h-6 wac-w-48" />
                <Skeleton className="wac-h-4 wac-w-full" />
                <Skeleton className="wac-h-4 wac-w-3/4" />
              </div>
            </CardContent>
          </Card>
        ))}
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

  return (
    <div className="wac-grid wac-grid-cols-1 wac-gap-6 lg:wac-grid-cols-2">
      <Card>
        <CardHeader>
          <div className="wac-flex wac-items-center wac-gap-3">
            <div className="wac-flex wac-h-10 wac-w-10 wac-items-center wac-justify-center wac-rounded-lg wac-bg-primary-soft">
              <SearchIcon className="wac-h-5 wac-w-5 wac-text-primary-soft-foreground" />
            </div>
            <CardTitle>{__('Zero-Result Searches', 'woo-ai-copilot')}</CardTitle>
          </div>
        </CardHeader>
        <CardContent>
          {searches.length === 0 ? (
            <div className="wac-py-8 wac-text-center">
              <p className="wac-text-sm wac-text-muted-foreground">
                {__('No zero-result searches recorded.', 'woo-ai-copilot')}
              </p>
            </div>
          ) : (
            <ul className="wac-space-y-4">
              {searches.map((s) => (
                <li key={s.id} className="wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <div className="wac-flex wac-items-start wac-justify-between wac-gap-2">
                    <div className="wac-flex-1">
                      <p className="wac-font-medium">"{s.query_term}"</p>
                      <div className="wac-mt-1 wac-flex wac-items-center wac-gap-2">
                        <Badge variant="secondary">{s.hit_count} hits</Badge>
                      </div>
                      {s.suggestion ? (
                        <p className="wac-mt-2 wac-text-sm wac-text-muted-foreground">
                          {s.suggestion.explanation}
                        </p>
                      ) : (
                        <Button
                          size="sm"
                          variant="outline"
                          className="wac-mt-2"
                          onClick={() => suggestFix(s.id)}
                          disabled={suggestingId === s.id}
                        >
                          {suggestingId === s.id ? (
                            <>
                              <Loader2 className="wac-mr-1 wac-h-3 wac-w-3 wac-animate-spin" />
                              {__('Generating…', 'woo-ai-copilot')}
                            </>
                          ) : (
                            __('Get Suggestion', 'woo-ai-copilot')
                          )}
                        </Button>
                      )}
                    </div>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <div className="wac-flex wac-items-center wac-gap-3">
            <div className="wac-flex wac-h-10 wac-w-10 wac-items-center wac-justify-center wac-rounded-lg wac-bg-primary-soft">
              <MessageSquare className="wac-h-5 wac-w-5 wac-text-primary-soft-foreground" />
            </div>
            <CardTitle>{__('Pending Reviews', 'woo-ai-copilot')}</CardTitle>
          </div>
        </CardHeader>
        <CardContent>
          {reviews.length === 0 ? (
            <div className="wac-py-8 wac-text-center">
              <p className="wac-text-sm wac-text-muted-foreground">
                {__('No pending reviews.', 'woo-ai-copilot')}
              </p>
            </div>
          ) : (
            <ul className="wac-space-y-4">
              {reviews.map((r) => (
                <li key={r.id} className="wac-rounded-lg wac-border wac-border-border wac-p-4">
                  <div className="wac-flex wac-items-start wac-justify-between wac-gap-2">
                    <div className="wac-flex-1">
                      <div className="wac-flex wac-items-center wac-gap-2">
                        <p className="wac-font-medium">{r.product_name}</p>
                        <Badge variant="secondary">{r.rating}/5</Badge>
                      </div>
                      <p className="wac-mt-2 wac-text-sm wac-text-muted-foreground">
                        {r.content.substring(0, 100)}…
                      </p>
                      <Button
                        size="sm"
                        variant="outline"
                        className="wac-mt-2"
                        onClick={() => draftReply(r.id)}
                        disabled={draftingId === r.id}
                      >
                        {draftingId === r.id ? (
                          <>
                            <Loader2 className="wac-mr-1 wac-h-3 wac-w-3 wac-animate-spin" />
                            {__('Drafting…', 'woo-ai-copilot')}
                          </>
                        ) : (
                          __('Draft Reply', 'woo-ai-copilot')
                        )}
                      </Button>
                    </div>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>
    </div>
  );
}