import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { mockApi } from './test/api';
import { App, normalizePath } from './App';

describe('App', () => {
  beforeEach(() => {
    mockApi();
  });

  it('renders the start page from the API', async () => {
    render(<App path="/" />);
    expect(document.title).toBe('SingoldTakt – Pendeln ab Schwabmünchen');
    expect(await screen.findByRole('heading', { level: 1 })).toBeInTheDocument();
  });

  it.each([
    ['/impressum', 'Impressum – SingoldTakt', 'Impressum'],
    ['/methodik', 'Methodik – SingoldTakt', 'Methodik'],
    ['/datenschutz/', 'Datenschutz – SingoldTakt', 'Datenschutz'],
    ['/gibt-es-nicht', 'Seite nicht gefunden – SingoldTakt', 'Seite nicht gefunden'],
  ])('renders %s', (path, title, heading) => {
    render(<App path={path} />);
    expect(document.title).toBe(title);
    expect(screen.getByRole('heading', { level: 1, name: heading })).toBeInTheDocument();
  });

  it('shows the disclaimer, the sources and the legal links in the footer', () => {
    render(<App path="/impressum" />);
    expect(screen.getByText(/OpenBoards/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'piebro/deutsche-bahn-data' })).toBeInTheDocument();
    expect(screen.getByText(/kein Angebot der Bahn, der BRB oder der Stadt/i)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Impressum' })).toHaveAttribute('href', '/impressum');
    expect(screen.getByRole('link', { name: 'Datenschutz' })).toHaveAttribute('href', '/datenschutz');
  });

  it('normalizes trailing slashes', () => {
    expect(normalizePath('')).toBe('/');
    expect(normalizePath('/impressum//')).toBe('/impressum');
  });
});
