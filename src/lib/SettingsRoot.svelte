<script lang="ts">
  import { Badge, Section, Divider, Clickable, Icon } from '@yan-ad/woopify';
  import { ChevronRight, UserRoundCog, Truck, ShieldCheck, CircleDollarSign, MapPin, Database, PackageSearch, Trash2 } from '@lucide/svelte';
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import { ExternalLink as WoopifyExternalLink } from '@lucide/svelte';
  import { CircleAlert, Package } from '@lucide/svelte';
  import { Banner } from '@yan-ad/woopify';
  import { Button, ButtonGroup, PasswordField, Switch } from '@yan-ad/woopify';
  import { IconLink } from '@tabler/icons-svelte';
  import type { SettingsBootstrap } from './settings/types';
  import { postWordPressAction } from './wordpress/ajax';
  import { isInternalSettingsUrl, navigateSettings } from './settings/navigation';

  const settingIcons = { account: UserRoundCog, tracking: Truck, courier: Truck, insurance: ShieldCheck, cod: CircleDollarSign, location: MapPin, technical: Database, product: PackageSearch, shipping: MapPin, webhook: Database };

  let { bootstrap }: { bootstrap: SettingsBootstrap } = $props();
  function initialToggle(kind: 'insurance' | 'cod'): boolean {
    return bootstrap.toggles?.[kind] ?? false;
  }
  let setupKey = $state('');
  let connecting = $state(false);
  let error = $state('');
  let insurance = $state(initialToggle('insurance'));
  let cod = $state(initialToggle('cod'));
  let saving = $state<'insurance' | 'cod' | null>(null);

  async function connect(): Promise<void> {
    const key = setupKey.trim();
    if (!key) {
      error = bootstrap.i18n.enterSetupKey;
      return;
    }

    connecting = true;
    error = '';

    try {
      await postWordPressAction('kiriof_store_integration_data', {
        setup_key: key,
      });
      window.location.reload();
    } catch (requestError) {
      error =
        requestError instanceof Error ? requestError.message : bootstrap.i18n.connectionFailed;
      connecting = false;
    }
  }

  async function saveToggle(kind: 'insurance' | 'cod', checked: boolean): Promise<void> {
    const previous = kind === 'insurance' ? insurance : cod;
    if (kind === 'insurance') {
      insurance = checked;
    } else {
      cod = checked;
    }
    saving = kind;
    error = '';

    try {
      await postWordPressAction(
        kind === 'insurance' ? 'kiriof_store_insurance_data' : 'kiriof_store_config_data',
        kind === 'insurance'
          ? { enable_insurance: checked ? 'yes' : 'no' }
          : { enable_cod: checked ? 'yes' : 'no' },
      );
    } catch (requestError) {
      if (kind === 'insurance') {
        insurance = previous;
      } else {
        cod = previous;
      }
      error = requestError instanceof Error ? requestError.message : bootstrap.i18n.saveFailed;
    } finally {
      saving = null;
    }
  }
</script>

  {#snippet headerMenu()}
    {#each bootstrap.toolbar.menu?.items ?? [] as item}
      <HeaderButton variant="tertiary" href={item.href} target="_blank">{item.label}</HeaderButton>
    {/each}
  {/snippet}

<AppRoot
  title={bootstrap.toolbar.title}
  titleHref={bootstrap.toolbar.rootUrl}
  logo={bootstrap.toolbar.logoUrl}
  breadcrumbs={bootstrap.toolbar.title !== bootstrap.toolbar.rootLabel ? [{ label: bootstrap.toolbar.rootLabel, href: bootstrap.toolbar.rootUrl }] : []}
  moreActions={bootstrap.toolbar.menu?.items.length ? headerMenu : undefined}
  moreActionsLabel={bootstrap.toolbar.menu?.label}
>
  {#snippet actions()}
    {#if bootstrap.toolbar.update}{#await import('$lib/ui/PluginUpdateDialog.svelte') then dialog}<dialog.default update={bootstrap.toolbar.update} />{/await}{/if}
  {/snippet}
  <Page heading={bootstrap.toolbar.title}>
{#if bootstrap.mode === 'unconfigured'}
  <section
    class="kiriof-shadcn kiriof-connect kiriof-settings-content"
    aria-labelledby="kiriof-connect-title"
  >
    <div class="kiriof-connect__identity" aria-hidden="true">
      <span>W</span>
      <span class="kiriof-connect__link">
        <IconLink size={18} stroke={2} />
      </span>
      <span class="kiriof-connect__brand">K</span>
    </div>
    <h2 id="kiriof-connect-title">KiriminAja</h2>
    <form
      onsubmit={(event) => {
        event.preventDefault();
        void connect();
      }}
    >
      <PasswordField
        id="kiriof-setup-key"
        label={bootstrap.i18n.setupKey}
        bind:value={setupKey}
        placeholder={bootstrap.i18n.setupKeyPlaceholder}
        autocomplete="off"
      />
      {#if error}
        <Banner tone="critical" icon={CircleAlert}>{error}</Banner>
      {/if}
      <ButtonGroup>
        <Button type="submit" disabled={connecting} loading={connecting} variant="primary">
          {connecting ? bootstrap.i18n.connecting : bootstrap.i18n.connect}
        </Button>
        <Button variant="secondary" href={bootstrap.helpUrl} target="_blank" icon={WoopifyExternalLink}>
          {bootstrap.i18n.howToConnect}
        </Button>
      </ButtonGroup>
    </form>
  </section>
{:else}
  <div class="grid gap-6">
    {#if error}
      <Banner tone="critical" icon={CircleAlert}>{error}</Banner>
    {/if}
    {#if bootstrap.productAlert}
      {@const productAlert = bootstrap.productAlert}
      <Banner
        tone={productAlert.tone === 'warning' ? 'warning' : 'info'}
        heading={productAlert.title}
        icon={Package}
      >
        {productAlert.description}
        {#snippet secondaryActions()}
          <a href={productAlert.href}>{productAlert.status}</a>
        {/snippet}
      </Banner>
    {/if}
    <div class="grid gap-8">
    {#each bootstrap.groups ?? [] as group}
      <Section heading={group.label} padding="none">
        {#each group.items as item, index}
          {#if index > 0}<div class="px-4"><Divider /></div>{/if}
          {#if item.toggle === 'insurance'}
            <div class="grid grid-cols-[20px_minmax(0,1fr)] gap-3 p-4">
              <Icon type={settingIcons[item.icon]} />
              <div class="grid min-w-0 gap-3">
                <div><div>{item.label}</div><div>{item.description}</div></div>
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-4">
                  <strong>{bootstrap.i18n.internationalInsurance || 'International Insurance'}</strong>
                  <Badge tone="info">{bootstrap.i18n.comingSoon || 'Coming Soon'}</Badge>
                </div>
                <div class="flex items-center justify-between gap-3 rounded-lg border border-border p-4">
                  <strong>{bootstrap.i18n.domesticInsurance || 'Domestic Insurance'}</strong>
                  <Switch accessibilityLabel={item.label} bind:checked={() => insurance, (checked) => { void saveToggle('insurance', checked); }} disabled={saving === 'insurance'} />
                </div>
              </div>
            </div>
          {:else if item.toggle}
            <div class="grid grid-cols-[20px_minmax(0,1fr)_auto] items-center gap-3 p-4">
              <Icon type={settingIcons[item.icon]} />
              <div class="min-w-0"><div>{item.label}</div><div>{item.description}</div></div>
              <Switch accessibilityLabel={item.label} bind:checked={() => cod, (checked) => { void saveToggle('cod', checked); }} disabled={saving === 'cod'} />
            </div>
          {:else}
            <Clickable href={item.href} target={item.external ? '_blank' : undefined} inlineSize="fill" padding="base"
              onclick={(event) => {
                if (isInternalSettingsUrl(item.href) && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
                  event.preventDefault();
                  navigateSettings(item.href!);
                }
              }}>
              <span class="grid grid-cols-[20px_minmax(0,1fr)_auto] items-center gap-3">
                <Icon type={settingIcons[item.icon]} />
                <span class="min-w-0"><span class="block">{item.label}</span><span class="block">{item.description}</span></span>
                <span class="flex items-center gap-3">
                  {#if item.status}<Badge tone={item.statusTone === 'warning' ? 'warning' : 'success'}>{item.status}</Badge>{/if}
                  <Icon type={ChevronRight} />
                </span>
              </span>
            </Clickable>
          {/if}
        {/each}
        {#if group.items.some(item => item.key === 'technical')}
          <div class="px-4"><Divider /></div>
          <div class="grid grid-cols-[20px_minmax(0,1fr)_auto] items-center gap-3 p-4">
            <Icon type={Trash2} />
            <div><div>{bootstrap.i18n.clearDataOnUninstall || 'Clear Data on Uninstall'}</div><div>{bootstrap.i18n.clearDataUnavailable || 'Automatic data cleanup on uninstall is not available yet.'}</div></div>
            <Badge tone="info">{bootstrap.i18n.comingSoon || 'Coming Soon'}</Badge>
          </div>
        {/if}
      </Section>
    {/each}
    </div>
  </div>
{/if}
  </Page>
  {#if bootstrap.toolbar.announcement}{#await import('$lib/ui/RevampAnnouncementDialog.svelte') then dialog}<dialog.default announcement={bootstrap.toolbar.announcement} />{/await}{/if}
</AppRoot>
