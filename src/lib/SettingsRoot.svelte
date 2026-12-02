<script lang="ts">
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import PluginUpdateDialog from '$lib/ui/PluginUpdateDialog.svelte';
  import RevampAnnouncementDialog from '$lib/ui/RevampAnnouncementDialog.svelte';
  import { ExternalLink as WoopifyExternalLink } from '@lucide/svelte';
  import { Button, ButtonGroup, Switch } from '@yan-ad/woopify';
  import { IconChevronRight, IconLink } from '@tabler/icons-svelte';
  import SettingsIcon from './settings/SettingsIcon.svelte';
  import type { SettingsBootstrap } from './settings/types';
  import { postWordPressAction } from './wordpress/ajax';
  import { isInternalSettingsUrl, navigateSettings } from './settings/navigation';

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
    {#if bootstrap.toolbar.update}<PluginUpdateDialog update={bootstrap.toolbar.update} />{/if}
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
    <label class="kiriof-connect__label" for="kiriof-setup-key">
      {bootstrap.i18n.setupKey}
    </label>
    <input
      id="kiriof-setup-key"
      class="kiriof-connect__input"
      type="text"
      bind:value={setupKey}
      placeholder={bootstrap.i18n.setupKeyPlaceholder}
      autocomplete="off"
      onkeydown={(event) => event.key === 'Enter' && connect()}
    />
    {#if error}
      <p class="kiriof-settings-root__message is-error" role="alert">{error}</p>
    {/if}
    <ButtonGroup>
      <Button type="button" disabled={connecting} loading={connecting} onclick={connect} variant="primary">
        {connecting ? bootstrap.i18n.connecting : bootstrap.i18n.connect}
      </Button>
      <Button variant="secondary" href={bootstrap.helpUrl} target="_blank" icon={WoopifyExternalLink}>
        {bootstrap.i18n.howToConnect}
      </Button>
    </ButtonGroup>
  </section>
{:else}
  <div class="kiriof-shadcn kiriof-settings-root kiriof-settings-content">
    {#if error}
      <p class="kiriof-settings-root__message is-error" role="alert">{error}</p>
    {/if}
    {#if bootstrap.productAlert}
      <a
        class:warning={bootstrap.productAlert.tone === 'warning'}
        class="kiriof-product-alert"
        href={bootstrap.productAlert.href}
      >
        <span class="kiriof-product-alert__icon">
          <SettingsIcon name="product" />
        </span>
        <span class="kiriof-product-alert__copy">
          <strong>{bootstrap.productAlert.title}</strong>
          <span>{bootstrap.productAlert.description}</span>
        </span>
        <span class="kiriof-product-alert__status">
          {bootstrap.productAlert.status}
        </span>
        <IconChevronRight
          class="kiriof-product-alert__chevron"
          size={18}
          stroke={2}
          aria-hidden="true"
        />
      </a>
    {/if}
    {#each bootstrap.groups ?? [] as group, groupIndex}
      <section class="kiriof-settings-group" aria-labelledby={`kiriof-group-${groupIndex}`}>
        <h2 id={`kiriof-group-${groupIndex}`} class="kiriof-settings-group__title">
          {group.label}
        </h2>
        <div class="kiriof-settings-group__items">
          {#each group.items as item}
            {#if item.toggle}
              <div class="kiriof-setting-item">
                <span class="kiriof-setting-item__icon">
                  <SettingsIcon name={item.icon} />
                </span>
                <span class="kiriof-setting-item__copy">
                  <strong>{item.label}</strong>
                  <span>{item.description}</span>
                </span>
                <Switch
                  accessibilityLabel={item.label}
                  bind:checked={() => item.toggle === 'insurance' ? insurance : cod, (checked) => { void saveToggle(item.toggle!, checked); }}
                  disabled={saving === item.toggle}
                />
              </div>
            {:else}
              <a
                class="kiriof-setting-item"
                href={item.href}
                target={item.external ? '_blank' : undefined}
                rel={item.external ? 'noopener noreferrer' : undefined}
                onclick={(event) => {
                  if (isInternalSettingsUrl(item.href)) {
                    event.preventDefault();
                    navigateSettings(item.href!);
                  }
                }}
              >
                <span class="kiriof-setting-item__icon">
                  <SettingsIcon name={item.icon} />
                </span>
                <span class="kiriof-setting-item__copy">
                  <strong>{item.label}</strong>
                  <span>{item.description}</span>
                </span>
                {#if item.status}
                  <span
                    class:warning={item.statusTone === 'warning'}
                    class="kiriof-setting-item__status"
                  >
                    {item.status}
                  </span>
                {/if}
                <IconChevronRight
                  class="kiriof-setting-item__chevron"
                  size={18}
                  stroke={2}
                  aria-hidden="true"
                />
              </a>
            {/if}
          {/each}
        </div>
      </section>
    {/each}
  </div>
{/if}
  </Page>
  {#if bootstrap.toolbar.announcement}<RevampAnnouncementDialog announcement={bootstrap.toolbar.announcement} />{/if}
</AppRoot>
