<script lang="ts">
  import { Check } from '@lucide/svelte';

  let { title, description }: { title: string; description: string } = $props();

  const colors = ['bg-primary', 'bg-emerald-500', 'bg-amber-400', 'bg-sky-500'];
  // Fixed ring of confetti: direction and distance come from the index.
  const confetti = Array.from({ length: 16 }, (_, index) => {
    const angle = (index / 16) * Math.PI * 2;
    const distance = index % 2 ? 72 : 108;
    return {
      x: `${Math.round(Math.cos(angle) * distance)}px`,
      y: `${Math.round(Math.sin(angle) * distance)}px`,
      color: colors[index % colors.length],
    };
  });
</script>

<div class="grid justify-items-center gap-3 overflow-hidden px-4 py-8 text-center">
  <div class="relative grid size-20 place-items-center" aria-hidden="true">
    {#each confetti as piece, index (index)}
      <span class="confetti absolute size-2 rounded-sm {piece.color}" style:--x={piece.x} style:--y={piece.y}></span>
    {/each}
    <span class="halo absolute inset-0 rounded-full bg-emerald-500"></span>
    <span class="medal relative grid size-20 place-items-center rounded-full bg-emerald-500 text-white">
      <Check size={40} strokeWidth={3} />
    </span>
  </div>
  <div class="rise grid justify-items-center gap-2">
    <h2 class="m-0 text-xl font-semibold text-foreground">{title}</h2>
    <p class="m-0 max-w-md text-sm text-muted-foreground">{description}</p>
  </div>
</div>

<style>
  .medal {
    animation: pop 600ms cubic-bezier(0.2, 1.6, 0.4, 1) both;
  }
  .halo {
    animation: halo 900ms ease-out 250ms both;
  }
  .confetti {
    animation: burst 1100ms ease-out 300ms both;
  }
  .rise {
    animation: rise 500ms ease-out 350ms both;
  }
  @keyframes pop {
    from { transform: scale(0) rotate(-45deg); }
    to { transform: scale(1) rotate(0); }
  }
  @keyframes halo {
    from { opacity: 0.5; transform: scale(1); }
    to { opacity: 0; transform: scale(2); }
  }
  @keyframes burst {
    0% { opacity: 0; transform: translate(0, 0) scale(0.4); }
    20% { opacity: 1; }
    100% { opacity: 0; transform: translate(var(--x), var(--y)) rotate(220deg) scale(1); }
  }
  @keyframes rise {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
  }
  @media (prefers-reduced-motion: reduce) {
    .medal, .rise { animation: none; }
    .halo, .confetti { display: none; }
  }
</style>
