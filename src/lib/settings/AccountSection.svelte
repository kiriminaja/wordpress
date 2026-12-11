<script lang="ts">
  import { Page, Section, Stack, Box, Text, Badge, Button, ButtonGroup, PasswordField, Banner, Modal, Link } from '@yan-ad/woopify';
  import { CircleAlert, Info, Link as ConnectionIcon } from '@lucide/svelte';
  import { postWordPressAction } from '../wordpress/ajax';
  import { navigateSettings } from './navigation';
  import type { AccountBootstrap } from './types';
  const helpId = $props.id();
  let helpOpen = $state(false);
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
      window.dispatchEvent(new Event('kiriof:workspace-refresh'));
    } catch (error) {
      message = error instanceof Error ? error.message : bootstrap.i18n.connectionFailed;
    } finally {
      busy = false;
    }
  }
  function refresh(): void {
    if (!busy) navigateSettings(window.location.href);
  }
</script>

<Page heading={bootstrap.toolbar.title} inlineSize="base">
  {#snippet secondaryActions()}
    <ButtonGroup>
      <Button variant="secondary" disabled={busy} onclick={refresh}>{bootstrap.i18n.refresh || 'Refresh'}</Button>
      <Button variant="secondary" commandFor={helpId} command="--show">{bootstrap.i18n.credentialsHelp || 'How to obtain credentials'}</Button>
    </ButtonGroup>
  {/snippet}
  <Section heading={bootstrap.i18n.connection}>
    <form method="post" onsubmit={(event) => { event.preventDefault(); if (!busy) void updateConnection(); }}>
      <Stack direction="block" gap="large">
        {#if connected && profile}
          <Box border="base" borderRadius="base" padding="base">
            <Stack direction="inline" alignItems="center" justifyContent="space-between" gap="base">
              <Stack direction="block" gap="small-200">
                <Stack direction="inline" alignItems="center" gap="small">
                  <Text fontWeight="semibold">{profile.name}</Text>
                  {#if profile.paymentMethod}<Badge>{profile.paymentMethod}</Badge>{/if}
                </Stack>
                <Text color="subdued">{profile.email}</Text>
              </Stack>
              <Stack direction="inline" alignItems="center" gap="small">
                <Badge>{(bootstrap.i18n.couriersEnabled || '%s couriers enabled').replace('%s', String(bootstrap.couriers.length))}</Badge>
                <Badge tone="success" icon={ConnectionIcon}>{bootstrap.i18n.linkedAccount}</Badge>
              </Stack>
            </Stack>
          </Box>
        {:else if connected}
          <Banner tone="critical" icon={CircleAlert}>{profileError ? bootstrap.i18n.accountUnavailable : bootstrap.i18n.connectedUnavailable}</Banner>
        {/if}
        <PasswordField id="kiriof-account-key" label={bootstrap.i18n.setupKey} required bind:value={setupKey} placeholder={bootstrap.i18n.setupKeyPlaceholder} autocomplete="off" disabled={busy} />
        <Banner tone="info" icon={Info}>
          <Text fontWeight="semibold">{bootstrap.i18n.privacyTitle}</Text>
          {' '}{bootstrap.i18n.agreementPrefix}{' '}
          <Link href={bootstrap.termsUrl} target="_blank">{bootstrap.i18n.terms}</Link>
          {' '}{bootstrap.i18n.agreementAnd}{' '}
          <Link href={bootstrap.privacyUrl} target="_blank">{bootstrap.i18n.privacy}</Link>.
        </Banner>
        {#if message}<Banner tone="critical" icon={CircleAlert}>{message}</Banner>{/if}
        <div>
          <Button type="submit" variant="primary" icon={ConnectionIcon} disabled={busy || !setupKey.trim()} loading={busy}>
            {busy ? bootstrap.i18n.connecting : connected ? bootstrap.i18n.updateConnection : bootstrap.i18n.connect}
          </Button>
        </div>
      </Stack>
    </form>
  </Section>
</Page>
<Modal id={helpId} bind:open={helpOpen} heading={bootstrap.i18n.credentialsTitle}>
  <ol>
    {#each bootstrap.i18n.credentialsSteps as step, index}
      <li>{step}{#if index === 0}{' '}<Link href={bootstrap.dashboardUrl} target="_blank">{bootstrap.dashboardUrl}</Link>{/if}</li>
    {/each}
  </ol>
</Modal>
