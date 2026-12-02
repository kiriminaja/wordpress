import { configureIcons } from '@yan-ad/woopify';
import { ChevronLeft, ChevronRight, ChevronDown, ChevronsUpDown, Check, CircleAlert, Ellipsis, Eye, EyeOff, CircleCheck, Info, Minus, X, Columns3, ArrowUpDown, GripVertical, Search, CirclePlus, CircleX } from '@lucide/svelte';

// AppRoot uses named icons internally; application controls pass components directly.
configureIcons({
  'menu-horizontal': Ellipsis,
  'chevron-left': ChevronLeft,
  'chevron-right': ChevronRight, ChevronRight,
  'chevron-down': ChevronDown,
  select: ChevronsUpDown,
  check: Check,
  minus: Minus,
  'alert-circle': CircleAlert,
  view: Eye,
  hide: EyeOff,
  'check-circle': CircleCheck,
  info: Info,
  x: X,
  'layout-columns3': Columns3,
  sort: ArrowUpDown,
  drag: GripVertical, ArrowUpDown, GripVertical,
  'plus-circle': CirclePlus,
  search: Search,
  'x-circle': CircleX,
});
