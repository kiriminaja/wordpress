import { describe, expect, test } from 'bun:test';
import { readFileSync } from 'node:fs';
import { happy } from './helpers/ui-runtime';

// Only the module boundary is replaced: route selection, events, fetches, asset
// readiness, persistent host ownership and history all execute the production entry.
// Components are protocol fakes, not coverage of Svelte rendering or CSS.
const entry = new Bun.Transpiler({ loader: 'ts' })
  .transformSync(
    readFileSync(new URL('../src/entries/admin-workspace.ts', import.meta.url), 'utf8'),
  )
  .replace(/^import\s*(?!\()[^;]*;\s*$/gm, '')
  .replace(/\bimport\s*\(/g, '__load(');
const execute = new Function(
  'window',
  'document',
  'navigator',
  'history',
  'DOMParser',
  'fetch',
  'AbortController',
  'mount',
  'unmount',
  'AdminLayout',
  '__load',
  entry,
);

const definitions = {
  transactions: ['kiriminaja-transaction', 'transactions', 'TransactionsApp'],
  detail: ['kiriminaja-transaction-detail', 'transaction-detail', 'TransactionDetail'],
  payments: ['kiriminaja-request-pickup', 'payments', 'PaymentsList'],
  pickup: ['kiriminaja-request-pickup-detail', 'pickup-detail', 'PickupDetail'],
  settings: ['kiriminaja-setting', 'settings', 'SettingsRoot'],
} as const;
type Route = keyof typeof definitions;

function deferred<T>() {
  let resolve!: (value: T) => void;
  let reject!: (error: Error) => void;
  const promise = new Promise<T>((yes, no) => {
    resolve = yes;
    reject = no;
  });
  return { promise, resolve, reject };
}

function url(route: Route, extra = '') {
  return `https://fixture.test/wp-admin/admin.php?page=${definitions[route][0]}${extra}`;
}

function shell(route: Route, payload: object | null = {}, assets = '') {
  const name = definitions[route][1];
  return `<html><head><title>${route}</title>${assets}</head><body>
    <section data-kiriof-${name}-page>
      <div data-kiriof-${name}-root aria-busy="true">
        <div data-kiriof-workspace-boot aria-hidden="true">Loading workspace</div>
      </div>
      ${payload === null ? '' : `<script type="application/json" data-kiriof-${name}-payload>${JSON.stringify(payload)}</script>`}
    </section></body></html>`;
}

async function until(check: () => boolean, label = 'runtime update') {
  for (let attempt = 0; attempt < 200; attempt++) {
    if (check()) return;
    await new Promise((resolve) => setTimeout(resolve, 1));
  }
  throw new Error(`Timed out waiting for ${label}`);
}

function runtime(route: Route = 'transactions', payload: object | null = {}, supportsUpdate = true) {
  const window = new happy.Window({
    url: url(route),
    settings: { disableJavaScriptFileLoading: true, disableJavaScriptEvaluation: true },
  });
  window.document.write(shell(route, payload));
  // Route script readiness is driven explicitly, never by a network request.
  const append = window.document.body.append.bind(window.document.body);
  window.document.body.append = (...nodes: any[]) => {
    for (const node of nodes) {
      if (node?.tagName === 'SCRIPT' && node.hasAttribute('src')) node.removeAttribute('src');
    }
    append(...nodes);
  };
  const loads: string[] = [];
  const mounts: {
    component: string;
    target: HTMLElement;
    props: Record<string, any>;
    boot: boolean;
  }[] = [];
  const unmounts: unknown[] = [];
  const layoutMounts: { target: HTMLElement; node: HTMLElement; props: Record<string, any> }[] = [];
  const layoutUnmounts: unknown[] = [];
  const pages: { component: string; props: Record<string, any>; toolbar?: unknown; key: string }[] = [];
  const updates: { component: string; bootstrap: object }[] = [];
  const requests: {
    url: string;
    options: RequestInit;
    response: ReturnType<typeof deferred<Response>>;
  }[] = [];
  const gates = new Map<string, ReturnType<typeof deferred<void>>>();
  const modules = new Map<string, Promise<{ default: string }>>();
  const loadCalls = new Map<string, number>();
  const importDelays = new Map<string, ReturnType<typeof deferred<void>>>();
  let onMount: ((component: string) => void) | undefined;
  let mountError: Error | undefined;
  let navigationAllowed = true;
  const guards: string[] = [];
  let reloads = 0;
  Object.defineProperty(window.location, 'reload', {
    configurable: true,
    value: () => {
      reloads++;
    },
  });
  const load = (path: string) => {
    const name = path.split('/').at(-1)!.replace('.svelte', '');
    const call = (loadCalls.get(name) ?? 0) + 1;
    loadCalls.set(name, call);
    if (!modules.has(path)) {
      loads.push(name);
      modules.set(
        path,
        (gates.get(name)?.promise ?? Promise.resolve()).then(() => ({ default: name })),
      );
    }
    const delay = importDelays.get(`${name}:${call}`);
    return delay ? delay.promise.then(() => modules.get(path)!) : modules.get(path)!;
  };
  const fetch = (value: URL, options: RequestInit) => {
    const response = deferred<Response>();
    requests.push({ url: String(value), options, response });
    // Intentionally ignore abort here, like a response already queued by the
    // browser: sequence guards must still reject stale results.
    return response.promise;
  };
  return {
    window,
    loads,
    mounts,
    unmounts,
    layoutMounts,
    layoutUnmounts,
    pages,
    guards,
    allowNavigation(allowed: boolean) {
      navigationAllowed = allowed;
    },
    updates,
    requests,
    gates,
    loadCalls,
    importDelays,
    onMount(callback: (component: string) => void) {
      onMount = callback;
    },
    get reloads() {
      return reloads;
    },
    failMount(error: Error) {
      mountError = error;
    },
    start() {
      execute(
        window,
        window.document,
        window.navigator,
        window.history,
        window.DOMParser,
        fetch,
        AbortController,
        (component: string, options: { target: HTMLElement; props: Record<string, any> }) => {
          if (mountError) throw mountError;
          const node = window.document.createElement('div');
          expect(component).toBe('AdminLayout');
          node.dataset.runtimeAppRoot = 'true';
          options.target.append(node);
          layoutMounts.push({ ...options, node });
          let child: { node: HTMLElement; component: string } | undefined;
          // Model the layout's disposable child outlet separately from the sole
          // Svelte mount; replacing a child must never replace this AppRoot node.
          const replacePage = (page: (typeof pages)[number]) => {
            if (child) {
              unmounts.push(child);
              child.node.remove();
            }
            pages.push(page);
            const target = window.document.createElement('div');
            const content = window.document.createElement('p');
            content.dataset.runtimeComponent = page.component;
            target.append(content);
            node.append(target);
            child = { node: target, component: page.component };
            mounts.push({
              component: page.component,
              target,
              props: page.props,
              boot: !!options.target.querySelector('[data-kiriof-workspace-boot]'),
            });
            onMount?.(page.component);
          };
          replacePage(options.props.initialPage);
          return {
            node,
            updatePage: async (page: (typeof pages)[number]) => replacePage(page),
            canUpdateBootstrap: () => supportsUpdate && !!child && ['TransactionsApp', 'PaymentsList'].includes(child.component),
            updateBootstrap: async (bootstrap: object) => {
              updates.push({ component: child!.component, bootstrap });
            },
            guardNavigation: async (navigate: () => Promise<void>) => {
              guards.push(child!.component);
              if (!navigationAllowed) return false;
              await navigate();
              return true;
            },
          };
        },
        (component: { node: HTMLElement }) => {
          layoutUnmounts.push(component);
          component.node.remove();
        },
        'AdminLayout',
        load,
      );
    },
    link(route: Route, attributes: Record<string, string> = {}, extra = '') {
      const anchor = window.document.createElement('a');
      anchor.href = url(route, extra);
      for (const [name, value] of Object.entries(attributes)) anchor.setAttribute(name, value);
      window.document.body.append(anchor);
      return anchor;
    },
    event(anchor: HTMLAnchorElement, type: string) {
      const event = new window.MouseEvent(type, { bubbles: true, cancelable: true, button: 0 });
      anchor.dispatchEvent(event);
      return event;
    },
    respond(index: number, route: Route, assets = '', payload = {}) {
      requests[index].response.resolve(new Response(shell(route, payload, assets)));
    },
    close() {
      window.happyDOM.abort();
    },
  };
}

async function ready(app: ReturnType<typeof runtime>) {
  app.start();
  await until(() => app.mounts.length === 1, 'initial mount');
  // Allow startup's awaited render continuation to finish.
  await new Promise((resolve) => setTimeout(resolve, 0));
}

describe('workspace entry routing runtime (component import/mount protocol fakes)', () => {
  test('the layout receives the entry navigation callback and routes without remounting the shell', async () => {
    const app = runtime();
    try {
      await ready(app);
      const layout = app.layoutMounts[0];
      expect(typeof layout.props.onNavigate).toBe('function');
      expect(layout.props.onNavigate).toBe(app.mounts[0].props.onNavigate);
      const navigation = layout.props.onNavigate(new URL(url('payments')));
      await until(() => app.requests.length === 1, 'layout navigation fetch');
      expect(app.requests[0].url).toBe(url('payments'));
      app.respond(0, 'payments');
      await navigation;
      expect(app.window.location.href).toBe(url('payments'));
      expect(app.guards).toEqual(['TransactionsApp']);
      expect(app.layoutMounts).toHaveLength(1);
      expect(app.layoutUnmounts).toHaveLength(0);
      expect(app.window.document.querySelector('[data-runtime-app-root]')).toBe(layout.node);
    } finally {
      app.close();
    }
  });

  test('workspace fallback matches admin.php rather than the current admin pathname', async () => {
    const app = runtime();
    try {
      await ready(app);
      app.window.history.replaceState(null, '', '/wp-admin/edit.php?page=kiriminaja-transaction');
      const unrelated = app.link('pickup', { href: '/wp-admin/edit.php?page=kiriminaja-request-pickup-detail' });
      let intercepted: boolean | undefined;
      app.window.document.addEventListener('click', (event) => {
        intercepted = event.defaultPrevented;
        event.preventDefault();
      }, { once: true });
      app.event(unrelated, 'click');
      expect(intercepted).toBe(false);
      expect(app.requests).toHaveLength(0);
      expect(app.event(app.link('pickup'), 'click').defaultPrevented).toBe(true);
      expect(app.requests).toHaveLength(1);
      app.respond(0, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      expect(app.layoutMounts).toHaveLength(1);
    } finally {
      app.close();
    }
  });

  test('data-native-navigation excludes ordinary and _self workspace clicks from routing', async () => {
    const app = runtime();
    try {
      await ready(app);
      for (const attributes of [
        { 'data-native-navigation': '' },
        { 'data-native-navigation': '', target: '_self' },
      ]) {
        const anchor = app.link('pickup', attributes);
        let intercepted: boolean | undefined;
        app.window.document.addEventListener('click', (event) => {
          intercepted = event.defaultPrevented;
          event.preventDefault();
        }, { once: true });
        app.event(anchor, 'click');
        expect(intercepted).toBe(false);
      }
      expect(app.requests).toHaveLength(0);
      expect(app.guards).toEqual([]);
      expect(app.mounts).toHaveLength(1);
    } finally {
      app.close();
    }
  });

  test('explicit _self workspace anchors are intercepted', async () => {
    const app = runtime();
    try {
      await ready(app);
      expect(app.event(app.link('pickup', { target: '_self' }), 'click').defaultPrevented).toBe(true);
      expect(app.requests).toHaveLength(1);
      expect(app.requests[0].url).toBe(url('pickup'));
      app.respond(0, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      expect(app.layoutMounts).toHaveLength(1);
    } finally {
      app.close();
    }
  });

  test('starting the entry twice retains one layout and child without duplicate navigation listeners', async () => {
    const app = runtime();
    try {
      app.start();
      app.start();
      await until(() => app.mounts.length > 0, 'initial singleton mount');
      await new Promise((resolve) => setTimeout(resolve, 0));
      expect(app.layoutMounts).toHaveLength(1);
      expect(app.mounts).toHaveLength(1);
      expect(app.window.document.querySelectorAll('[data-runtime-app-root]')).toHaveLength(1);
      expect(app.window.document.querySelectorAll('[data-runtime-component]')).toHaveLength(1);
      app.event(app.link('payments'), 'click');
      await until(() => app.requests.length > 0, 'singleton navigation fetch');
      expect(app.requests).toHaveLength(1);
      expect(app.guards).toEqual(['TransactionsApp']);
      app.respond(0, 'payments');
      await until(() => app.window.location.href === url('payments'));
      expect(app.requests).toHaveLength(1);
      expect(app.layoutMounts).toHaveLength(1);
      expect(app.mounts).toHaveLength(2);
      expect(app.unmounts).toHaveLength(1);
      expect(app.layoutUnmounts).toHaveLength(0);
      expect(app.window.document.querySelectorAll('[data-runtime-component]')).toHaveLength(1);
    } finally {
      app.close();
    }
  });

  test('one layout and AppRoot retain DOM identity across every route and settings section', async () => {
    const app = runtime();
    try {
      await ready(app);
      const layout = app.layoutMounts[0];
      const shell = layout.target.parentElement;
      const payload = shell!.querySelector('script');
      const visits: { route: Route; payload: Record<string, any>; extra?: string; component: string }[] = [
        { route: 'detail', payload: {}, extra: '&adjust_deficit=1', component: 'TransactionDetail' },
        { route: 'payments', payload: {}, component: 'PaymentsList' },
        { route: 'pickup', payload: {}, component: 'PickupDetail' },
        { route: 'settings', payload: { view: 'account' }, component: 'AccountSection' },
        { route: 'settings', payload: { view: 'technical' }, component: 'TechnicalSection' },
        { route: 'settings', payload: {}, component: 'SettingsRoot' },
        { route: 'transactions', payload: {}, component: 'TransactionsApp' },
      ];
      for (const [index, visit] of visits.entries()) {
        const previousChild = app.mounts.at(-1)!.target;
        const toolbar = { title: visit.component };
        app.event(app.link(visit.route, {}, visit.extra), 'click');
        app.respond(index, visit.route, '', { ...visit.payload, toolbar });
        await until(() => app.mounts.length === index + 2);
        await until(() => app.window.location.href === url(visit.route));
        expect(app.layoutMounts).toHaveLength(1);
        expect(app.layoutUnmounts).toHaveLength(0);
        expect(app.window.document.querySelector('[data-runtime-app-root]')).toBe(layout.node);
        expect(layout.node.isConnected).toBe(true);
        expect(app.window.document.querySelector(`[data-kiriof-${definitions[visit.route][1]}-root]`)).toBe(layout.target);
        expect(app.window.document.querySelector(`[data-kiriof-${definitions[visit.route][1]}-page]`)).toBe(shell);
        expect(shell!.querySelector('script')).toBe(payload);
        expect(previousChild.isConnected).toBe(false);
        expect(app.unmounts).toHaveLength(index + 1);
        expect(app.pages.at(-1)!.component).toBe(visit.component);
        expect(app.pages.at(-1)!.toolbar).toEqual(toolbar);
        expect(app.pages.at(-1)!.key).not.toBe(app.pages.at(-2)!.key);
        if (visit.route === 'detail') expect(app.mounts.at(-1)!.props.openAdjustDeficit).toBe(true);
      }
    } finally {
      app.close();
    }
  });

  test('layout navigation guard can refuse navigation without fetching or replacing content', async () => {
    const app = runtime('settings', { view: 'account' });
    try {
      await ready(app);
      const child = app.mounts[0].target;
      app.allowNavigation(false);
      expect(app.event(app.link('pickup'), 'click').defaultPrevented).toBe(true);
      await new Promise((resolve) => setTimeout(resolve, 0));
      expect(app.guards).toEqual(['AccountSection']);
      expect(app.requests).toHaveLength(0);
      expect(child.isConnected).toBe(true);
      expect(app.unmounts).toHaveLength(0);
      app.allowNavigation(true);
      app.event(app.link('pickup'), 'click');
      app.respond(0, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      expect(app.guards).toEqual(['AccountSection', 'AccountSection']);
      expect(app.layoutMounts).toHaveLength(1);
      expect(app.unmounts).toHaveLength(1);
    } finally {
      app.close();
    }
  });

  for (const route of ['transactions', 'payments'] as const) {
    test(`${route} navigation updates the mounted list and ignores stale payloads`, async () => {
      const app = runtime(route, { revision: 'initial' });
      try {
        await ready(app);
        const name = definitions[route][1];
        const shell = app.window.document.querySelector(`[data-kiriof-${name}-page]`)!;
        const host = app.mounts[0].target;
        const node = host.querySelector('[data-runtime-component]');
        const historyLength = app.window.history.length;
        app.event(app.link(route, {}, '&key=stale'), 'click');
        app.event(app.link(route, {}, '&key=current'), 'click');
        expect(app.requests[0].options.signal!.aborted).toBe(true);
        app.respond(1, route, '', { revision: 'current', rows: [{ id: 42 }] });
        await until(() => app.window.location.href === url(route, '&key=current'));
        expect(app.updates).toEqual([{
          component: definitions[route][2],
          bootstrap: { revision: 'current', rows: [{ id: 42 }] },
        }]);
        expect(app.window.document.querySelector(`[data-kiriof-${name}-page]`)).toBe(shell);
        expect(host.querySelector('[data-runtime-component]')).toBe(node);
        expect(JSON.parse(shell.querySelector(`[data-kiriof-${name}-payload]`)!.textContent!))
          .toEqual({ revision: 'current', rows: [{ id: 42 }] });
        expect(app.window.history.length).toBe(historyLength + 1);
        app.respond(0, route, '', { revision: 'stale' });
        await new Promise((resolve) => setTimeout(resolve, 20));
        expect(app.updates).toHaveLength(1);
        expect(app.mounts).toHaveLength(1);
        expect(app.unmounts).toHaveLength(0);
        expect(app.layoutMounts).toHaveLength(1);
        expect(app.layoutUnmounts).toHaveLength(0);
        expect(app.pages).toHaveLength(1);
        expect(shell.isConnected).toBe(true);
        expect(app.window.location.href).toBe(url(route, '&key=current'));
        expect(app.window.history.length).toBe(historyLength + 1);
        expect(app.window.document.title).toBe(route);
        expect(JSON.parse(shell.querySelector(`[data-kiriof-${name}-payload]`)!.textContent!).revision).toBe('current');

        const nextRoute = route === 'transactions' ? 'payments' : 'transactions';
        app.event(app.link(nextRoute), 'click');
        app.respond(2, nextRoute);
        await until(() => app.window.location.href === url(nextRoute));
        expect(shell.isConnected).toBe(true);
        expect(app.mounts).toHaveLength(2);
        expect(app.unmounts).toHaveLength(1);
        expect(app.mounts[1].component).toBe(definitions[nextRoute][2]);
        expect(app.updates).toHaveLength(1);
      } finally {
        app.close();
      }
    });

    test(`${route} without an exported updater falls back to remounting`, async () => {
      const app = runtime(route, {}, false);
      try {
        await ready(app);
        const host = app.mounts[0].target;
        app.event(app.link(route, {}, '&key=new'), 'click');
        app.respond(0, route, '', { revision: 'new' });
        await until(() => app.window.location.href === url(route, '&key=new'));
        expect(host.isConnected).toBe(false);
        expect(app.mounts).toHaveLength(2);
        expect(app.unmounts).toHaveLength(1);
        expect(app.updates).toEqual([]);
        expect(app.mounts[1].props[route === 'payments' ? 'initialBootstrap' : 'bootstrap'])
          .toEqual({ revision: 'new' });
      } finally {
        app.close();
      }
    });
  }

  test('a detached startup host is not mounted when its import resolves', async () => {
    const app = runtime();
    const gate = deferred<void>();
    app.gates.set('TransactionsApp', gate);
    try {
      app.start();
      app.window.document.querySelector('[data-kiriof-transactions-page]')!.remove();
      gate.resolve();
      await new Promise((resolve) => setTimeout(resolve, 10));
      expect(app.mounts).toHaveLength(0);
    } finally {
      app.close();
    }
  });

  test('a rejected stale startup import cannot replace the current workspace with an error', async () => {
    const app = runtime();
    const gate = deferred<void>();
    app.gates.set('TransactionsApp', gate);
    try {
      app.start();
      app.window.dispatchEvent(
        new app.window.CustomEvent('kiriof:settings-navigate', {
          detail: { href: url('pickup') },
        }),
      );
      app.respond(0, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      gate.reject(new Error('stale chunk unavailable'));
      await new Promise((resolve) => setTimeout(resolve, 10));
      expect(app.window.document.querySelector('button')).toBeNull();
      expect(
        app.window.document.querySelector('[data-runtime-component="PickupDetail"]'),
      ).not.toBeNull();
    } finally {
      app.close();
    }
  });

  test('navigation during a delayed startup import retains the host but rejects stale ownership', async () => {
    const app = runtime();
    const gate = deferred<void>();
    app.gates.set('TransactionsApp', gate);
    try {
      app.start();
      const host = app.window.document.querySelector('[data-kiriof-transactions-root]')!;
      expect(app.event(app.link('pickup'), 'click').defaultPrevented).toBe(true);
      app.respond(0, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      gate.resolve();
      await new Promise((resolve) => setTimeout(resolve, 10));
      expect(host.isConnected).toBe(true);
      expect(app.mounts.map((record) => record.component)).toEqual(['PickupDetail']);
      app.event(app.link('payments'), 'click');
      app.respond(1, 'payments');
      await until(() => app.window.location.href === url('payments'));
      expect(app.unmounts).toHaveLength(1);
      expect(
        app.window.document.querySelector('[data-runtime-component="PickupDetail"]'),
      ).toBeNull();
    } finally {
      app.close();
    }
  });

  test('overlapping render imports never take ownership from the newer component', async () => {
    const app = runtime();
    const gate = deferred<void>();
    app.importDelays.set('AccountSection:2', gate);
    try {
      await ready(app);
      app.event(app.link('settings', {}, '&section=account'), 'click');
      app.respond(0, 'settings', '', { view: 'account' });
      await until(() => app.loadCalls.get('AccountSection') === 2);
      const staleHost = app.window.document.querySelector('[data-kiriof-settings-root]')!;
      app.event(app.link('pickup'), 'click');
      app.respond(1, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      gate.resolve();
      await new Promise((resolve) => setTimeout(resolve, 10));
      expect(staleHost.isConnected).toBe(true);
      expect(app.mounts.map((record) => record.component)).toEqual([
        'TransactionsApp',
        'PickupDetail',
      ]);
      app.event(app.link('payments'), 'click');
      app.respond(2, 'payments');
      await until(() => app.window.location.href === url('payments'));
      expect(app.unmounts).toHaveLength(2);
      expect(
        app.window.document.querySelector('[data-runtime-component="PickupDetail"]'),
      ).toBeNull();
    } finally {
      app.close();
    }
  });

  test('navigation triggered during mount disposes that render without losing the next owner', async () => {
    const app = runtime();
    try {
      await ready(app);
      app.onMount((component) => {
        if (component === 'AccountSection') app.event(app.link('pickup'), 'click');
      });
      app.event(app.link('settings', {}, '&section=account'), 'click');
      app.respond(0, 'settings', '', { view: 'account' });
      await until(() => app.requests.length === 2);
      app.respond(1, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      expect(app.unmounts).toHaveLength(2);
      app.event(app.link('payments'), 'click');
      app.respond(2, 'payments');
      await until(() => app.window.location.href === url('payments'));
      expect(app.unmounts).toHaveLength(3);
    } finally {
      app.close();
    }
  });

  for (const section of ['cache', 'webhooks', 'CaChE', 'WEB!HOOKS']) {
    test(`settings ${section} preload matches the technical bootstrap`, async () => {
      const app = runtime();
      try {
        await ready(app);
        const anchor = app.link('settings', {}, `&section=${section}`);
        app.event(anchor, 'pointerover');
        expect(app.loads).toEqual(['TransactionsApp', 'TechnicalSection']);
        app.event(anchor, 'click');
        app.respond(0, 'settings', '', { view: 'technical' });
        await until(() => app.mounts.length === 2);
        expect(app.mounts[1].component).toBe('TechnicalSection');
        expect(app.loads).toEqual(['TransactionsApp', 'TechnicalSection']);
      } finally {
        app.close();
      }
    });
  }

  test('navigation preloads the bootstrap view rather than a different URL section', async () => {
    const app = runtime();
    try {
      await ready(app);
      app.event(app.link('settings', {}, '&section=account'), 'click');
      app.respond(0, 'settings', '', { view: 'technical' });
      await until(() => app.mounts.length === 2);
      expect(app.loads).toEqual(['TransactionsApp', 'TechnicalSection']);
    } finally {
      app.close();
    }
  });

  for (const route of Object.keys(definitions) as Route[]) {
    test(`${route} startup imports only its active component and retains boot through mount`, async () => {
      const app = runtime(route);
      const gate = deferred<void>();
      app.gates.set(definitions[route][2], gate);
      try {
        app.start();
        expect(app.loads).toEqual([definitions[route][2]]);
        expect(app.mounts).toHaveLength(0);
        expect(app.window.document.querySelector('[data-kiriof-workspace-boot]')).not.toBeNull();
        gate.resolve();
        await until(() => app.mounts.length === 1);
        expect(app.mounts[0].boot).toBe(true);
        expect(app.mounts[0].component).toBe(definitions[route][2]);
        expect(app.window.document.querySelector('[data-kiriof-workspace-boot]')).toBeNull();
        expect(app.layoutMounts[0].target.classList.contains('is-mounted')).toBe(true);
      } finally {
        app.close();
      }
    });
  }

  for (const [view, component] of [
    ['account', 'AccountSection'],
    ['couriers', 'CouriersSection'],
    ['tracking', 'TrackingSection'],
    ['technical', 'TechnicalSection'],
  ]) {
    test(`settings ${view} loads only its selected section`, async () => {
      const app = runtime('settings', { view });
      try {
        await ready(app);
        expect(app.loads).toEqual([component]);
        expect(app.mounts[0].props.bootstrap).toEqual({ view });
      } finally {
        app.close();
      }
    });
  }

  test('hover and focus preload route code, including pickup detail, without page fetches', async () => {
    const app = runtime();
    try {
      await ready(app);
      app.event(app.link('pickup'), 'pointerover');
      app.event(app.link('settings', {}, '&section=account'), 'focusin');
      await until(() => app.loads.length === 3);
      expect(app.loads).toEqual(['TransactionsApp', 'PickupDetail', 'AccountSection']);
      expect(app.requests).toHaveLength(0);
      expect(app.mounts).toHaveLength(1);
      expect(app.window.location.href).toBe(url('transactions'));
    } finally {
      app.close();
    }
  });

  for (const connection of [
    { saveData: true },
    { effectiveType: '2g' },
    { effectiveType: 'slow-2g' },
  ]) {
    test(`preloading is disabled for ${JSON.stringify(connection)}`, async () => {
      const app = runtime();
      try {
        await ready(app);
        Object.defineProperty(app.window.navigator, 'connection', {
          value: connection,
          configurable: true,
        });
        app.event(app.link('pickup'), 'pointerover');
        app.event(app.link('payments'), 'focusin');
        expect(app.loads).toEqual(['TransactionsApp']);
        expect(app.requests).toHaveLength(0);
      } finally {
        app.close();
      }
    });
  }

  test('external, download and new-tab anchors are neither intercepted nor preloaded', async () => {
    const app = runtime();
    try {
      await ready(app);
      const links = [
        app.link('pickup', { download: '' }),
        app.link('payments', { target: '_blank' }),
        app.link('settings', {
          href: 'https://external.test/wp-admin/admin.php?page=kiriminaja-setting',
        }),
      ];
      for (const anchor of links) {
        app.event(anchor, 'pointerover');
        app.event(anchor, 'focusin');
        // Cancel native default after production delegation, avoiding happy-dom
        // navigation while still observing whether the entry intercepted it.
        let intercepted = false;
        const cancelNative = (event: Event) => {
          intercepted = event.defaultPrevented;
          event.preventDefault();
        };
        app.window.document.addEventListener('click', cancelNative, { once: true });
        app.event(anchor, 'click');
        expect(intercepted).toBe(false);
      }
      expect(app.loads).toEqual(['TransactionsApp']);
      expect(app.requests).toHaveLength(0);
    } finally {
      app.close();
    }
  });

  for (const failure of ['payload', 'import', 'mount'] as const) {
    test(`${failure} startup failure preserves a visible retry instead of an empty root`, async () => {
      const app = runtime('transactions', failure === 'payload' ? null : {});
      if (failure === 'import') {
        const gate = deferred<void>();
        app.gates.set('TransactionsApp', gate);
        app.start();
        gate.reject(new Error('chunk unavailable'));
      } else {
        if (failure === 'mount') app.failMount(new Error('mount failed'));
        app.start();
      }
      try {
        await until(() => !!app.window.document.querySelector('button'), 'retry UI');
        const boot = app.window.document.querySelector('[data-kiriof-workspace-boot]');
        expect(boot).not.toBeNull();
        expect(boot!.hasAttribute('aria-hidden')).toBe(false);
        expect(boot!.textContent).toContain('Unable to load the workspace.');
        const retry = boot!.querySelector('button')!;
        expect(retry.textContent).toBe('Retry');
        retry.click();
        expect(app.reloads).toBe(1);
        expect(app.mounts).toHaveLength(0);
      } finally {
        app.close();
      }
    });
  }

  test('soft navigation retains the mounted shell until route script and component are ready', async () => {
    const app = runtime();
    try {
      await ready(app);
      const oldShell = app.window.document.querySelector('[data-kiriof-transactions-page]');
      const component = deferred<void>();
      app.gates.set('PickupDetail', component);
      expect(app.event(app.link('pickup'), 'click').defaultPrevented).toBe(true);
      expect(app.requests).toHaveLength(1);
      expect(app.requests[0].options.credentials).toBe('same-origin');
      expect(app.requests[0].options.headers).toEqual({ 'X-KiriminAja-Workspace': 'admin' });
      app.respond(
        0,
        'pickup',
        '<script id="kiriof-request-pickup-js" src="https://fixture.test/pickup.js"></script>',
      );
      await until(
        () => !!app.window.document.getElementById('kiriof-request-pickup-js'),
        'route script',
      );
      expect(oldShell!.isConnected).toBe(true);
      expect(app.unmounts).toHaveLength(0);
      expect(app.window.location.href).toBe(url('transactions'));
      app.window.document
        .getElementById('kiriof-request-pickup-js')!
        .dispatchEvent(new app.window.Event('load'));
      await until(() => app.loads.includes('PickupDetail'));
      expect(oldShell!.isConnected).toBe(true);
      expect(app.unmounts).toHaveLength(0);
      component.resolve();
      await until(() => app.window.location.href === url('pickup'), 'pickup history');
      expect(oldShell!.isConnected).toBe(true);
      expect(app.unmounts).toHaveLength(1);
      expect(app.mounts.at(-1)!.component).toBe('PickupDetail');
      expect(app.window.document.title).toBe('pickup');
    } finally {
      app.close();
    }
  });

  test('a server redirect opens its own URL instead of rendering under the requested one', async () => {
    const app = runtime('settings');
    const assigned: string[] = [];
    Object.defineProperty(app.window.location, 'assign', {
      configurable: true,
      value: (value: string | URL) => assigned.push(String(value)),
    });
    try {
      await ready(app);
      const mounted = app.mounts.length;
      app.event(app.link('settings', {}, '&section=couriers'), 'click');
      const response = new Response(shell('settings'));
      Object.defineProperties(response, {
        redirected: { value: true },
        url: { value: url('settings', '&section=account') },
      });
      app.requests[0].response.resolve(response);
      await until(() => assigned.length === 1, 'redirect navigation');
      expect(assigned).toEqual([url('settings', '&section=account')]);
      expect(app.mounts).toHaveLength(mounted);
      expect(app.window.location.href).toBe(url('settings'));
    } finally {
      app.close();
    }
  });

  test('late stale fetch cannot replace the newer shell, title or history', async () => {
    const app = runtime();
    try {
      await ready(app);
      app.event(app.link('payments'), 'click');
      app.event(app.link('pickup'), 'click');
      expect(app.requests).toHaveLength(2);
      expect(app.requests[0].options.signal!.aborted).toBe(true);
      app.respond(1, 'pickup');
      await until(() => app.window.location.href === url('pickup'));
      const historyLength = app.window.history.length;
      const latest = app.window.document.querySelector('[data-kiriof-pickup-detail-page]');
      app.respond(0, 'payments');
      await new Promise((resolve) => setTimeout(resolve, 20));
      expect(latest!.isConnected).toBe(true);
      expect(app.mounts.map((mount) => mount.component)).toEqual([
        'TransactionsApp',
        'PickupDetail',
      ]);
      expect(app.window.location.href).toBe(url('pickup'));
      expect(app.window.history.length).toBe(historyLength);
      expect(app.window.document.title).toBe('pickup');
    } finally {
      app.close();
    }
  });
});
