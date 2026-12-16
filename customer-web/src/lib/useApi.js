import { useCallback, useEffect, useState } from 'react';
import { api } from './api';

/**
 * Hook GET sederhana: { data, error, loading, reload, setData }.
 */
export function useApi(path) {
  const [state, setState] = useState({ data: null, error: null, loading: true });

  const fetchData = useCallback(
    async (signal) => {
      setState((s) => ({ ...s, loading: true, error: null }));
      try {
        const result = await api(path, { signal });
        setState({ data: result.data, error: null, loading: false });
      } catch (error) {
        if (error.name === 'AbortError') return;
        setState({ data: null, error, loading: false });
      }
    },
    [path],
  );

  useEffect(() => {
    const controller = new AbortController();
    fetchData(controller.signal);
    return () => controller.abort();
  }, [fetchData]);

  const setData = useCallback((update) => {
    setState((s) => ({ ...s, data: typeof update === 'function' ? update(s.data) : update }));
  }, []);

  return { ...state, reload: () => fetchData(), setData };
}
