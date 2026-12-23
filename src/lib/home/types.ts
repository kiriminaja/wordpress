import type { ToolbarConfig } from '$lib/ui/toolbar';

export type HomeOverview = {
  total: number;
  onDelivery: number;
  delivered: number;
  returned: number;
  problem: number;
};

export type HomeProduct = {
  id: number;
  name: string;
  sku: string;
  image: string;
  sold: number;
};

export type HomeCourier = {
  code: string;
  name: string;
  shipped: number;
  delivered: number;
  returned: number;
};

export type HomeStats = {
  overview: HomeOverview;
  products: HomeProduct[];
  couriers: HomeCourier[];
};

export type HomeWidget = keyof HomeStats;

export type HomePeriod = { date_from: string; date_to: string; date_type: string };

export type HomeAnnouncement = {
  id: number;
  title: string;
  /** Sanitized HTML. */
  description: string;
  image: string;
  link: string;
  category: string;
  date: string;
};

export type HomeAnnouncementPage = {
  items: HomeAnnouncement[];
  page: number;
  totalPages: number;
};

export type HomeBootstrap = {
  toolbar: ToolbarConfig;
  credit: { topUpUrl: string; historyUrl: string } | null;
  /** A null widget failed to load on the server. */
  stats: { [Widget in HomeWidget]: HomeStats[Widget] | null };
  ajax: { url: string; nonce: string };
  i18n: Record<string, string>;
};
