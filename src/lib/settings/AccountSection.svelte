<script lang="ts">
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import PluginUpdateDialog from '$lib/ui/PluginUpdateDialog.svelte';
  import RevampAnnouncementDialog from '$lib/ui/RevampAnnouncementDialog.svelte';
  import { Link as WoopifyLink } from '@lucide/svelte';
  import { EyeOff as WoopifyEyeOff } from '@lucide/svelte';
  import { Eye as WoopifyEye } from '@lucide/svelte';
  import { Button, ButtonGroup, Tooltip } from '@yan-ad/woopify';
  import { IconInfoCircle, IconLink } from '@tabler/icons-svelte';
  import { Input } from '$lib/components/ui/input';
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
  let revealSetupKey = $state(false);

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
    {#if bootstrap.toolbar.update}<PluginUpdateDialog update={bootstrap.toolbar.update} />{/if}
  {/snippet}
  <Page heading={bootstrap.toolbar.title}>
<div class="kiriof-account kiriof-settings-content">
  <section class="kiriof-section-card kiriof-account-couriers">
    <h2>{bootstrap.i18n.enabledCouriers}</h2>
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
  </section>

  <section class="kiriof-section-card kiriof-connection-card">
    <h2>{bootstrap.i18n.connection}</h2>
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
            <span class="kiriof-linked-profile__badge">
              <IconLink />{bootstrap.i18n.linkedAccount}
            </span>
          </div>
        {:else if connected}
          <p class="kiriof-settings-root__message is-error">
            {profileError ? bootstrap.i18n.accountUnavailable : bootstrap.i18n.connectedUnavailable}
          </p>
        {/if}

        <label class="kiriof-connect__label" for="kiriof-account-key">
          {bootstrap.i18n.setupKey}
          <span aria-hidden="true">*</span>
        </label>
        <div class="kiriof-setup-key-field">
          <Input
            id="kiriof-account-key"
            class="kiriof-setup-key-input"
            type={revealSetupKey ? 'text' : 'password'}
            bind:value={setupKey}
            placeholder={bootstrap.i18n.setupKeyPlaceholder}
            autocomplete="off"
          />
          <Button
            variant="tertiary"
            type="button"
            onclick={() => (revealSetupKey = !revealSetupKey)}
            accessibilityLabel={revealSetupKey ? 'Hide setup key' : 'Show setup key'}
            icon={revealSetupKey ? WoopifyEyeOff : WoopifyEye}
          />
        </div>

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

        {#if message}<p class="kiriof-section-message error" role="alert">
            {message}
          </p>{/if}

        <ButtonGroup gap="base">
          <Button disabled={busy || !setupKey.trim()} onclick={updateConnection} variant="primary" icon={WoopifyLink}>
            <span>
              {busy
                ? bootstrap.i18n.connecting
                : connected
                  ? bootstrap.i18n.updateConnection
                  : bootstrap.i18n.connect}
            </span>
          </Button>
        </ButtonGroup>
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
  </section>
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}<RevampAnnouncementDialog announcement={bootstrap.toolbar.announcement} />{/if}
</AppRoot>
