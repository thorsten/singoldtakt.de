import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App, normalizePath } from './App';

describe('App', () => {
  it.each([
    ['/', 'Singoldtakt – Pendeln ab Schwabmünchen', 'Singoldtakt'],
    ['/impressum', 'Impressum – Singoldtakt', 'Impressum'],
    ['/datenschutz/', 'Datenschutz – Singoldtakt', 'Datenschutz'],
    ['/gibt-es-nicht', 'Seite nicht gefunden – Singoldtakt', 'Seite nicht gefunden'],
  ])('renders %s', (path, title, heading) => {
    render(<App path={path} />);
    expect(document.title).toBe(title);
    expect(screen.getByRole('heading', { level: 1, name: heading })).toBeInTheDocument();
  });

  it('shows the disclaimer and the legal links in the footer', () => {
    render(<App path="/" />);
    expect(screen.getByText(/kein Angebot der Bahn, der BRB oder der Stadt/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Impressum' })).toHaveAttribute('href', '/impressum');
    expect(screen.getByRole('link', { name: 'Datenschutz' })).toHaveAttribute('href', '/datenschutz');
  });

  it('normalizes trailing slashes', () => {
    expect(normalizePath('')).toBe('/');
    expect(normalizePath('/impressum//')).toBe('/impressum');
  });
});
