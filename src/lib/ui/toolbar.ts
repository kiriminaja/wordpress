import type { OnboardingBootstrap } from '$lib/onboarding/types';

export type ToolbarUpdate = {
  label: string;
  title: string;
  version: string;
  description: string;
  details: string[];
  changelog: string;
  changelogLabel: string;
  changelogUnavailable: string;
  primaryUrl: string;
  primaryLabel: string;
  primaryExternal: boolean;
  secondaryUrl: string;
  secondaryLabel: string;
  secondaryExternal: boolean;
  dismissUrl: string;
  dismissLabel: string;
  closeLabel: string;
};

export type ToolbarMenuItem = {
  label: string;
  href: string;
};

export type ToolbarMenu = {
  label: string;
  items: ToolbarMenuItem[];
};

export type ToolbarAnnouncement = {
  version: string;
  imageUrl: string;
  title: string;
  description: string;
  feedbackUrl: string;
  feedbackLabel: string;
  continueLabel: string;
};

export type ToolbarConfig = {
  logoUrl: string;
  rootUrl: string;
  rootLabel: string;
  title: string;
  onboarding?: OnboardingBootstrap;
  update?: ToolbarUpdate;
  announcement?: ToolbarAnnouncement;
  menu?: ToolbarMenu;
};
