<script lang="ts">
  import { Banner, Button } from '@yan-ad/woopify';
  import { LocateFixed, MapPin } from '@lucide/svelte';
  import { onMount } from 'svelte';
  import { resolveMapConfig, type MapProviderConfigInput } from '../../buyer/map/config';
  import type { MapSession } from '../../buyer/map/types';
  import { loadLeaflet } from '../transaction-detail/instant-route-map';

  let { config, latitude, longitude, label, locateLabel, unavailableLabel, locationFailedLabel, onSelect }: {
    config: MapProviderConfigInput;
    latitude: string;
    longitude: string;
    label: string;
    locateLabel: string;
    unavailableLabel: string;
    locationFailedLabel: string;
    onSelect: (latitude: string, longitude: string) => void;
  } = $props();

  let node: HTMLDivElement;
  let session = $state.raw<MapSession>();
  let error = $state('');

  onMount(() => {
    let disposed = false;
    void (async () => {
      try {
        const { createProviderMapSession } = await import('../../buyer/map/providers');
        const provider = resolveMapConfig(config);
        const leaflet = provider.provider === 'leaflet' ? await loadLeaflet() : undefined;
        if (disposed) return;
        const created = await createProviderMapSession({
          ...provider,
          node,
          leaflet,
          initial: latitude && longitude ? { latitude, longitude } : null,
          defaultCenter: [-6.2088, 106.8456],
          geolocation: navigator.geolocation,
          onSelect: (point) => {
            if (!disposed && point) onSelect(String(point.latitude), String(point.longitude));
          },
          onError: (code) => {
            if (!disposed) error = code === 'unavailable' ? unavailableLabel : locationFailedLabel;
          },
        });
        if (disposed) created.dispose();
        else if (created.isAvailable()) session = created;
        else error = unavailableLabel;
      } catch {
        if (!disposed) error = unavailableLabel;
      }
    })();
    return () => {
      disposed = true;
      session?.dispose();
    };
  });
</script>

<div class="grid gap-2">
  <span class="text-sm font-medium text-foreground">{label}</span>
  {#if error}<Banner tone="warning">{error}</Banner>{/if}
  <div class="relative isolate overflow-hidden rounded-lg border border-border">
    <div bind:this={node} class="h-56 w-full" role="region" aria-label={label}></div>
    <MapPin class="pointer-events-none absolute left-1/2 top-1/2 z-[1000] size-8 -translate-x-1/2 -translate-y-full text-primary" aria-hidden="true" />
    <div class="absolute right-2 top-2 z-[1000] rounded-full bg-card shadow-md">
      <Button icon={LocateFixed} accessibilityLabel={locateLabel} disabled={!session} onclick={() => session?.locate()} />
    </div>
  </div>
  {#if latitude && longitude}<span class="text-right text-xs tabular-nums text-muted-foreground">{latitude}, {longitude}</span>{/if}
</div>
