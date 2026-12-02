<script lang="ts">
  import { AppRoot, Page, Section, Icon, Button as HeaderButton } from '@yan-ad/woopify';
  import { CircleAlert, Truck, Link as WoopifyLink } from '@lucide/svelte';
  import { Banner } from '@yan-ad/woopify';
  import { Badge, Button, PasswordField, Tooltip } from '@yan-ad/woopify';
  import { IconInfoCircle } from '@tabler/icons-svelte';
  import { courierImage } from '$lib/transactions/courier-images';
  import { postWordPressAction } from '../wordpress/ajax';
  import type { AccountBootstrap } from './types';

  let { bootstrap }: { bootstrap: AccountBootstrap } = $props();
  function initialAccountState(): Pick<AccountBootstrap, 'connected' | 'profile' | 'profileError'> {
    return {
      connected: bootstrap.connected,
      profile: bootstrap.profile,
      profileError: bootstrap.profileError,
    };
  }
  const initialAccount = initialAccountState();
  let setupKey = $state('');
  let busy = $state(false);
  let message = $state('');
  let connected = $state(initialAccount.connected);
  let profile = $state(initialAccount.profile);
  let profileError = $state(initialAccount.profileError);

  async function updateConnection(): Promise<void> {
    if (!setupKey.trim()) {
      message = bootstrap.i18n.enterSetupKey;
      return;
    }

    busy = true;
    message = '';
    try {
      const response = await postWordPressAction<{
        connected?: boolean;
        profile?: AccountBootstrap['profile'];
        profileError?: boolean;
      }>('kiriof_store_integration_data', { setup_key: setupKey.trim() });
      connected = response.data?.connected ?? true;
      profile = response.data?.profile ?? profile;
      profileError = response.data?.profileError ?? !profile;
      setupKey = '';
    } catch (error) {
      message = error instanceof Error ? error.message : bootstrap.i18n.connectionFailed;
    } finally {
      busy = false;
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
<div class="kiriof-account kiriof-settings-content">
  <Section heading={bootstrap.i18n.enabledCouriers}>
    {#snippet graphic()}<Icon type={Truck} />{/snippet}
    {#if bootstrap.couriers.length}
      <div class="kiriof-account-courier-grid">
        {#each bootstrap.couriers as courier (courier.code)}
          <Tooltip content={courier.name}>
            {#snippet trigger()}
              {#if courierImage(courier.code, courier.name)}
                <img
                  src={courierImage(courier.code, courier.name)}
                  class="kiriof-courier-logo"
                  alt={courier.name}
                />
              {:else}
                <span>{courier.name}</span>
              {/if}
            {/snippet}
          </Tooltip>
        {/each}
      </div>
    {:else}
      <p class="description">—</p>
    {/if}
  </Section>

  <Section heading={bootstrap.i18n.connection}>
    {#snippet graphic()}<Icon type={WoopifyLink} />{/snippet}
    {#snippet supplemental()}
      {#if connected && profile}
        <Badge tone="success" icon={WoopifyLink}>{bootstrap.i18n.linkedAccount}</Badge>
      {/if}
    {/snippet}
    {#snippet primaryAction()}
      <Button disabled={busy || !setupKey.trim()} onclick={updateConnection} variant="primary" icon={WoopifyLink}>
        <span>
          {busy
            ? bootstrap.i18n.connecting
            : connected
              ? bootstrap.i18n.updateConnection
              : bootstrap.i18n.connect}
        </span>
      </Button>
    {/snippet}
    <div class="kiriof-connection-layout">
      <div class="kiriof-connection-form">
        {#if connected && profile}
          <div class="kiriof-linked-profile">
            <div>
              <div class="kiriof-linked-profile__name">
                <strong>{profile.name}</strong>
                {#if profile.paymentMethod}<span>
                    {profile.paymentMethod}
                  </span>{/if}
              </div>
              <span>{profile.email}</span>
            </div>
          </div>
        {:else if connected}
          <Banner tone="critical" icon={CircleAlert}>
            {profileError ? bootstrap.i18n.accountUnavailable : bootstrap.i18n.connectedUnavailable}
          </Banner>
        {/if}

        <PasswordField
          id="kiriof-account-key"
          label={bootstrap.i18n.setupKey}
          required
          bind:value={setupKey}
          placeholder={bootstrap.i18n.setupKeyPlaceholder}
          autocomplete="off"
        />

        <div class="kiriof-connection-consent">
          <IconInfoCircle />
          <div>
            <strong>{bootstrap.i18n.privacyTitle}</strong>
            <p>
              {bootstrap.i18n.agreementPrefix}
              <a href={bootstrap.termsUrl} target="_blank" rel="noopener noreferrer">
                {bootstrap.i18n.terms}
              </a>
              {bootstrap.i18n.agreementAnd}
              <a href={bootstrap.privacyUrl} target="_blank" rel="noopener noreferrer">
                {bootstrap.i18n.privacy}
              </a>.
            </p>
          </div>
        </div>

        {#if message}<Banner tone="critical" icon={CircleAlert}>
            {message}
          </Banner>{/if}

      </div>

      <aside class="kiriof-credentials-guide">
        <h3>{bootstrap.i18n.credentialsTitle}</h3>
        <ol>
          {#each bootstrap.i18n.credentialsSteps as step, index}
            <li>
              {#if index === 0}
                <span>{step}</span>
                <a href={bootstrap.dashboardUrl} target="_blank" rel="noopener noreferrer">
                  {bootstrap.dashboardUrl}
                </a>
              {:else}
                {step}
              {/if}
            </li>
          {/each}
        </ol>
      </aside>
    </div>
  </Section>
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}{#await import('$lib/ui/RevampAnnouncementDialog.svelte') then dialog}<dialog.default announcement={bootstrap.toolbar.announcement} />{/await}{/if}
</AppRoot>
