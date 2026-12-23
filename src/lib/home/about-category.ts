import { Info, Rocket, Truck } from '@lucide/svelte';

/** Category codes of the content feed. */
export function aboutCategory(code: string, i18n: Record<string, string>) {
  switch (code) {
    case '1':
      return { label: i18n.categoryInfo, icon: Info };
    case '2':
      return { label: i18n.categoryShipment, icon: Truck };
    case '3':
      return { label: i18n.categoryFeature, icon: Rocket };
    default:
      return null;
  }
}
