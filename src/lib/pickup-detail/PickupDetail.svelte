<script lang="ts">
  import { AppRoot, Page, Button as HeaderButton } from '@yan-ad/woopify';
  import PluginUpdateDialog from '$lib/ui/PluginUpdateDialog.svelte';
  import RevampAnnouncementDialog from '$lib/ui/RevampAnnouncementDialog.svelte';
  import { Truck as WoopifyTruck } from '@lucide/svelte';
  import { Printer as WoopifyPrinter } from '@lucide/svelte';
  import { Eye as WoopifyEye } from '@lucide/svelte';
  import { Badge, Button, Tooltip } from '@yan-ad/woopify';
  import { CircleCheck as BadgeCircleCheck, Clock as BadgeClock, Package as BadgePackage } from '@lucide/svelte';
  import { IconCash, IconCreditCard, IconMapPin } from '@tabler/icons-svelte';
  import { normalizeBadgeTone } from '$lib/admin-list/badge-tone';
  import * as Card from '$lib/components/ui/card';
  import * as Table from '$lib/components/ui/table';
  import KiriofCard from '$lib/ui/KiriofCard.svelte';
  import { courierImage } from '../transactions/courier-images';
  import type { PickupDetailBootstrap } from './types';

  let {
    bootstrap,
    onNavigate,
  }: {
    bootstrap: PickupDetailBootstrap;
    onNavigate?: (href: string | URL) => Promise<void> | void;
  } = $props();

  function currency(amount: number): string {
    return `Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(amount)}`;
  }

  function formatPhone(phone: string): string {
    const value = phone.trim();
    if (!value) return '';
    const digits = value.replace(/\D/g, '');
    if (!digits) return value;
    if (digits.startsWith('62')) return `+${digits}`;
    if (digits.startsWith('0')) return `+62${digits.slice(1)}`;
    if (digits.startsWith('8')) return `+62${digits}`;
    return `+${digits}`;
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
    {#snippet secondaryActions()}
 void onNavigate?.(href)}>
    {#if bootstrap.printAllUrl}
      <Button href={bootstrap.printAllUrl} target="_blank" variant="primary" icon={WoopifyPrinter}>
        <span>{bootstrap.i18n.printAll}</span>
      </Button>
    {/if}
  
    {/snippet}
<div class="kiriof-shadcn kiriof-admin-list-app kiriof-pickup-detail-app">
  

  {#if bootstrap.printError}
    <div class="kiriof-pickup-detail-alert" role="alert">
      {bootstrap.printError}
    </div>
  {/if}

  <section class="kiriof-summary-grid" aria-label="Pickup summary">
    {#each bootstrap.summary as item}
      <Card.Root size="sm" class="kiriof-pickup-summary-card">
        <Card.Content>
          <strong>{item.value}</strong>
          <span>{item.label}</span>
        </Card.Content>
      </Card.Root>
    {/each}
  </section>

  <KiriofCard class="kiriof-pickup-detail-card">
    <div class="kiriof-pickup-detail-filterbar">
      <div>
        <strong>{bootstrap.toolbar.title}</strong>
        <span><IconMapPin />{bootstrap.i18n.pickup}: {bootstrap.schedule}</span>
      </div>
    </div>

    <div class="kiriof-admin-list-tablewrap">
      <Table.Root class="kiriof-admin-list-table kiriof-pickup-detail-table">
        <Table.Header>
          <Table.Row>
            <Table.Head class="is-row-number">#</Table.Head>
            <Table.Head>{bootstrap.i18n.order}</Table.Head>
            <Table.Head>{bootstrap.i18n.courier}</Table.Head>
            <Table.Head>{bootstrap.i18n.airwaybill}</Table.Head>
            <Table.Head>{bootstrap.i18n.route}</Table.Head>
            <Table.Head>{bootstrap.i18n.packages}</Table.Head>
            <Table.Head>{bootstrap.i18n.codValue}</Table.Head>
            <Table.Head>{bootstrap.i18n.status}</Table.Head>
            <Table.Head class="is-actions">{bootstrap.i18n.action}</Table.Head>
          </Table.Row>
        </Table.Header>
        <Table.Body>
          {#if bootstrap.rows.length === 0}
            <Table.Row>
              <Table.Cell colspan={9} class="kiriof-empty-cell">
                {bootstrap.i18n.empty}
              </Table.Cell>
            </Table.Row>
          {/if}
          {#each bootstrap.rows as row (row.orderId)}
            <Table.Row>
              <Table.Cell class="is-row-number">{row.number}</Table.Cell>
              <Table.Cell>
                <a
                  class="kiriof-order-link"
                  href={row.orderUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  <strong>{row.orderId}</strong>
                </a>
                <strong class="kiriof-row-title">
                  {row.customer.name || '—'}
                </strong>
                {#if row.customer.phone}<a
                    class="kiriof-customer-phone"
                    href={`tel:${formatPhone(row.customer.phone)}`}
                  >
                    {formatPhone(row.customer.phone)}
                  </a>{/if}
                <span
                  class="kiriof-payment-type {row.customer.paymentLabel === 'COD'
                    ? 'is-cod'
                    : 'is-non-cod'}"
                >
                  {#if row.customer.paymentLabel === 'COD'}<IconCash />{:else}<IconCreditCard
                    />{/if}
                  {row.customer.paymentLabel}
                </span>
              </Table.Cell>
              <Table.Cell>
                <div class="kiriof-courier-summary">
                  {#if courierImage(row.courier.code, row.courier.service)}<img
                      class="kiriof-courier-logo"
                      src={courierImage(row.courier.code, row.courier.service)}
                      alt=""
                    />{/if}
                  <div class="kiriof-courier-summary__content">
                    <strong class="kiriof-row-title">
                      {row.courier.service}
                    </strong><span class="kiriof-row-muted">
                      {bootstrap.i18n.pickup}: {bootstrap.schedule}
                    </span>
                  </div>
                </div>
              </Table.Cell>
              <Table.Cell>
                <div class="kiriof-copy-field">
                  <span class="kiriof-row-label">AWB</span><span class="kiriof-copy-field__value">
                    <strong>{row.awb || '—'}</strong>
                  </span>
                </div>
                <div class="kiriof-copy-field">
                  <span class="kiriof-row-label">Order ID</span><span
                    class="kiriof-copy-field__value"
                  >
                    <code>{row.orderId}</code>
                  </span>
                </div>
              </Table.Cell>
              <Table.Cell>
                <strong class="kiriof-row-title">
                  {row.route.recipient || '—'}
                </strong>
                <span class="kiriof-row-muted">{row.route.origin} →</span>
                {#each row.route.addressLines as line}<span class="kiriof-row-muted">
                    {line}
                  </span>{/each}
              </Table.Cell>
              <Table.Cell>
                <div class="kiriof-package-fees">
                  <div>
                    <span>{bootstrap.i18n.weight}:</span><strong>
                      {row.package.weight > 0 ? `${row.package.weight} g` : '—'}
                    </strong>
                  </div>
                  <div>
                    <span>{bootstrap.i18n.shipping}:</span><strong>
                      {currency(row.package.shipping)}
                    </strong>
                  </div>
                  {#if row.package.insurance > 0}<div>
                      <span>{bootstrap.i18n.insurance}:</span><strong>
                        {currency(row.package.insurance)}
                      </strong>
                    </div>{/if}
                  {#if row.package.codFee > 0}<div>
                      <span>{bootstrap.i18n.codFee}:</span><strong>
                        {currency(row.package.codFee)}
                      </strong>
                    </div>{/if}
                  {#if row.package.discount > 0}<div class="is-discount">
                      <span>{bootstrap.i18n.discount}:</span><strong>
                        −{currency(row.package.discount)}
                      </strong>
                    </div>{/if}
                  <div class="is-total">
                    <span>{bootstrap.i18n.total}:</span><strong>
                      {currency(row.package.total)}
                    </strong>
                  </div>
                </div>
              </Table.Cell>
              <Table.Cell>
                <strong>{currency(row.package.codValue)}</strong>
              </Table.Cell>
              <Table.Cell>
                <Badge
                  tone={normalizeBadgeTone(row.status.tone)}
                  icon={row.status.tone === 'success'
                    ? BadgeCircleCheck
                    : row.status.tone === 'warning'
                      ? BadgeClock
                      : row.status.tone === 'primary'
                        ? BadgePackage
                        : row.status.tone === 'teal'
                          ? WoopifyTruck
                          : row.status.tone === 'info'
                            ? WoopifyTruck
                            : BadgePackage}
                >{row.status.label}</Badge>
              </Table.Cell>
              <Table.Cell class="is-actions">
                <div class="kiriof-row-actions">
                  {#if row.printUrl}<Tooltip content={bootstrap.i18n.print}>
                {#snippet trigger()}
                  <Button
                    href={row.printUrl}
                    target="_blank"
                    variant="secondary"
                    accessibilityLabel={bootstrap.i18n.print}
                    icon={WoopifyPrinter}
                  />
                {/snippet}
              </Tooltip>{/if}
                  <Tooltip content={bootstrap.i18n.detail}>
                    {#snippet trigger()}
                      <Button
                        href={row.orderUrl}
                        target="_blank"
                        variant="secondary"
                        accessibilityLabel={bootstrap.i18n.detail}
                        icon={WoopifyEye}
                      />
                    {/snippet}
                  </Tooltip>
                </div>
              </Table.Cell>
            </Table.Row>
          {/each}
        </Table.Body>
      </Table.Root>
    </div>
  </KiriofCard>
</div>
  </Page>
  {#if bootstrap.toolbar.announcement}<RevampAnnouncementDialog announcement={bootstrap.toolbar.announcement} />{/if}
</AppRoot>
