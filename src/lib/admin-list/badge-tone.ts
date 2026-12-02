import type { ComponentProps } from 'svelte';
import { Badge } from '@yan-ad/woopify';

type BadgeTone = NonNullable<ComponentProps<typeof Badge>['tone']>;

/** Translate server-side legacy status tones to Woopify's supported tones. */
export function normalizeBadgeTone(tone: string): BadgeTone {
  switch (tone) {
    case 'danger':
      return 'critical';
    case 'primary':
    case 'teal':
      return 'info';
    case 'auto':
    case 'neutral':
    case 'info':
    case 'success':
    case 'caution':
    case 'warning':
    case 'critical':
      return tone;
    default:
      return 'neutral';
  }
}
