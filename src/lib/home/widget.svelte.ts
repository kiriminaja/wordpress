import { homeAjax } from './ajax';
import type { HomeBootstrap, HomePeriod, HomeStats, HomeWidget } from './types';

/** One statistics widget: server-rendered figures, then refetched per period. */
export function createWidget<Widget extends HomeWidget>(
  widget: Widget,
  bootstrap: HomeBootstrap,
  dateType: string,
) {
  let data = $state.raw<HomeStats[Widget] | null>(bootstrap.stats[widget]);
  let loading = $state(false);
  let period = $state.raw<HomePeriod>({ date_from: '', date_to: '', date_type: dateType });
  let request: AbortController | null = null;

  async function load(next: HomePeriod = period): Promise<void> {
    period = next;
    request?.abort();
    const current = (request = new AbortController());
    loading = true;
    try {
      data = await homeAjax<HomeStats[Widget]>(
        bootstrap.ajax.url,
        'kiriof_home_stats',
        { nonce: bootstrap.ajax.nonce, widget, ...next },
        current.signal,
      );
    } catch {
      // Figures from another period would be misleading, so show the error instead.
      if (!current.signal.aborted) data = null;
    } finally {
      if (request === current) loading = false;
    }
  }

  return {
    get data() {
      return data;
    },
    get loading() {
      return loading;
    },
    get period() {
      return period;
    },
    load,
    abort: () => request?.abort(),
  };
}
