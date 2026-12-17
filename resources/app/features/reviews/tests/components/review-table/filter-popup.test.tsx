import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { MemoryRouter, useLocation } from 'react-router';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

import { endpoints } from '@/config/endpoints';
import FilterPopup from '@/features/reviews/components/review-table/filter-popup/filter-popup';
import { server } from '@/tests/msw/server';

const CurrentSearch = () => <output data-testid="search">{useLocation().search}</output>;

const renderPopup = (search = '') =>
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter initialEntries={[`/reviews${search}`]}>
        <FilterPopup counts={{ all: 9, pending: 2, approved: 6, hidden: 1, spam: 3 }} />
        <CurrentSearch />
      </MemoryRouter>
    </QueryClientProvider>,
  );

const pickStatus = async (current: RegExp, next: string) => {
  fireEvent.keyDown(screen.getByRole('button', { name: /Filter/ }), { key: 'Enter' });
  const trigger = (await screen.findByText(current)).closest('[role="combobox"]');
  fireEvent.keyDown(trigger!, { key: 'Enter' });
  fireEvent.keyDown(await screen.findByRole('option', { name: next }), { key: 'Enter' });
  fireEvent.click(screen.getByText('Apply Filter'));
};

const currentParams = () => new URLSearchParams(screen.getByTestId('search').textContent ?? '');

describe('Review FilterPopup', () => {
  beforeEach(() => {
    server.use(
      http.get(`*${endpoints.REVIEWS_SUMMARY}`, () =>
        HttpResponse.json({
          data: {
            count: 6,
            average: 4,
            breakdown: {},
            verified_count: 0,
            pending_count: 2,
            needs_reply_count: 4,
          },
        }),
      ),
      http.get(`*${endpoints.PRODUCTS}`, () => HttpResponse.json({ data: {} })),
    );
  });

  afterEach(cleanup);

  it('filters by need a reply from the status field', async () => {
    renderPopup('?status=hidden');

    await pickStatus(/^Hidden/, 'Need a reply (4)');

    expect(currentParams().get('needs_reply')).toBe('1');
    expect(currentParams().get('status')).toBeNull();
    expect(screen.getByText('1 Filter')).toBeTruthy();
  });

  it('shows the applied need a reply filter and clears it when a status is picked', async () => {
    renderPopup('?needs_reply=1');

    await pickStatus(/^Need a reply/, 'Hidden (1)');

    expect(currentParams().get('needs_reply')).toBeNull();
    expect(currentParams().get('status')).toBe('hidden');
  });
});
