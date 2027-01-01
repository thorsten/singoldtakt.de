import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { useQueryParam } from './useQueryParam';

const WAYS = ['hin', 'rueck'] as const;

afterEach(() => {
  window.history.replaceState(null, '', '/');
});

describe('useQueryParam', () => {
  it('reads the value from the URL', () => {
    window.history.replaceState(null, '', '/anschluss?richtung=rueck');
    const { result } = renderHook(() => useQueryParam('richtung', WAYS, 'hin'));
    expect(result.current[0]).toBe('rueck');
  });

  it('falls back on a missing or unknown value', () => {
    window.history.replaceState(null, '', '/anschluss?richtung=quer');
    const { result } = renderHook(() => useQueryParam('richtung', WAYS, 'hin'));
    expect(result.current[0]).toBe('hin');
  });

  it('writes a change to the URL and drops the default', () => {
    window.history.replaceState(null, '', '/anschluss?umstieg=buchloe');
    const { result } = renderHook(() => useQueryParam('richtung', WAYS, 'hin'));

    act(() => result.current[1]('rueck'));
    expect(result.current[0]).toBe('rueck');
    expect(window.location.search).toBe('?umstieg=buchloe&richtung=rueck');

    act(() => result.current[1]('hin'));
    expect(result.current[0]).toBe('hin');
    expect(window.location.search).toBe('?umstieg=buchloe');
  });
});
