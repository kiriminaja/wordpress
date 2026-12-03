import type { Component } from 'svelte';
import type { ToolbarConfig } from '$lib/ui/toolbar';

/** A route's content; the workspace owns its surrounding AppRoot. */
export type LayoutPage = {
  component: Component<any>;
  props: Record<string, unknown>;
  toolbar: ToolbarConfig;
  key: string;
};

export type LayoutNavigation = () => void | Promise<void>;

export type LayoutPageInstance = {
  updateBootstrap?: (next: unknown) => void | Promise<void>;
  guardNavigation?: (navigate: LayoutNavigation) => boolean | Promise<boolean>;
};
