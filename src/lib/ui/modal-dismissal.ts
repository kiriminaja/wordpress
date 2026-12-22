import { onMount } from 'svelte';

/** Keep native Escape dismissal consistent with controlled Modal busy guards. */
export function guardModalDismissal(id: string, blocked: () => boolean): void {
  onMount(() => {
    const cancel = (event: Event) => {
      if ((event.target as HTMLElement).id === id && blocked()) event.preventDefault();
    };
    document.addEventListener('cancel', cancel, true);
    return () => document.removeEventListener('cancel', cancel, true);
  });
}
