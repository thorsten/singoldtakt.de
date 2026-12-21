import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { MetaResponse } from '../../api/types';
import { fixture, mockApi } from '../../test/api';
import { CollectorStatus } from './Header';

describe('CollectorStatus', () => {
  it('shows the last successful fetch', async () => {
    mockApi();
    render(<CollectorStatus />);
    expect(await screen.findByText('Schwabmünchen · Stand 19:13')).toBeInTheDocument();
  });

  it('says when the collector is stale', async () => {
    const meta = fixture<MetaResponse>('/api/meta');
    mockApi({ '/api/meta': { ...meta, collector: { ...meta.collector, stale: true } } });
    render(<CollectorStatus />);
    expect(await screen.findByText('Schwabmünchen · veraltet, Stand 19:13')).toBeInTheDocument();
  });

  it('keeps its place while loading', () => {
    mockApi();
    render(<CollectorStatus />);
    expect(screen.getByText('Schwabmünchen · Stand 00:00')).toHaveClass('invisible');
  });
});
