import { useEffect, useRef, useState } from 'react';
import { getRealtimeState, onRealtimeState, subscribe } from './realtime';

/** Status koneksi WebSocket: 'connected' berarti pembaruan seketika aktif. */
export function useRealtimeState() {
  const [state, setState] = useState(getRealtimeState);
  useEffect(() => {
    setState(getRealtimeState());
    return onRealtimeState(setState);
  }, []);
  return state;
}

/** Jalankan handler setiap `event` datang di kanal publik `channel` (null = tidak berlangganan). */
export function useChannel(channel, event, handler) {
  const handlerRef = useRef(handler);
  useEffect(() => {
    handlerRef.current = handler;
  });

  useEffect(() => {
    if (!channel) return undefined;
    return subscribe(channel, event, (data) => handlerRef.current(data));
  }, [channel, event]);
}

/** Interval polling cadangan: lambat saat WebSocket tersambung, cepat bila tidak. */
export function usePolling(callback, { connectedMs, fallbackMs, enabled = true }) {
  const realtime = useRealtimeState();
  const callbackRef = useRef(callback);
  useEffect(() => {
    callbackRef.current = callback;
  });

  const delay = realtime === 'connected' ? connectedMs : fallbackMs;
  useEffect(() => {
    if (!enabled) return undefined;
    const id = setInterval(() => callbackRef.current(), delay);
    return () => clearInterval(id);
  }, [delay, enabled]);

  return realtime;
}
