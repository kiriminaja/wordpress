import type { MapProviderConfigInput } from '../../buyer/map/config';
export type SettingsIconName =
  | 'account'
  | 'tracking'
  | 'product'
  | 'shipping'
  | 'courier'
  | 'insurance'
  | 'cod'
  | 'location'
  | 'webhook'
  | 'technical';

export type SettingItem = {
  key: string;
  label: string;
  description: string;
  icon: SettingsIconName;
  href?: string;
  external?: boolean;
  status?: string;
  statusTone?: 'ready' | 'warning';
  toggle?: 'insurance' | 'cod';
};

export type GoogleMapsSummary = { configured: boolean; maskedKey: string };

export type GoogleMapsBootstrap = GoogleMapsSummary & {
  nonce: string;
  browserCheckUrl: string;
  i18n: {
    title: string;
    guidance: string;
    configured: string;
    notConfigured: string;
    keyLabel: string;
    placeholder: string;
    save: string;
    remove: string;
    busy: string;
    saved: string;
    failed: string;
    keyHint: string;
    showKey: string;
    hideKey: string;
    browserCheckTitle: string;
    browserCheckGuidance: string;
    originLabel: string;
    checking: string;
    checkAgain: string;
    browserReady: string;
    browserFailed: string;
    browserNetwork: string;
    browserTimeout: string;
    browserNotConfigured: string;
    previewTitle: string;
    details: string;
  };
};

export type TechnicalBootstrap = {
  view: 'technical';
  toolbar: ToolbarConfig;
  downloadLogUrl: string;
  callbacks: string[];
  googleMaps?: GoogleMapsBootstrap;
  region: {
    state: string;
    lastError: string;
    provinceCount: number;
    cityCount: number;
    updated: string;
    validUntil: string;
  };
  couriers: {
    cached: boolean;
    count: number;
    updated: string;
    validUntil: string;
  };
  i18n: {
    cacheTitle?: string;
    cacheName?: string;
    cacheEntries?: string;
    cacheAction?: string;
    regionTitle: string;
    regionDescription: string;
    courierTitle: string;
    courierDescription: string;
    logsTitle: string;
    callbacksTitle: string;
    callbacksDescription: string;
    noCallbacks: string;
    logsDescription: string;
    logsPrivacy: string;
    status: string;
    provinces: string;
    cities: string;
    couriers: string;
    lastUpdated: string;
    validUntil: string;
    refreshRegion: string;
    scheduling: string;
    refreshing: string;
    cacheUpdated: string;
    refreshFailed: string;
    flushCouriers: string;
    flushing: string;
    cacheRefreshed: string;
    flushFailed: string;
    cached: string;
    notCached: string;
    downloadLog: string;
  };
};

export type TrackingBootstrap = {
  view: 'tracking';
  toolbar: ToolbarConfig;
  pages: Array<{ id: number; title: string; url: string; editUrl: string }>;
  i18n: {
    guideTitle: string;
    guideSteps: string[];
    pagesTitle: string;
    emptyTitle: string;
    emptyDescription: string;
    view: string;
    edit: string;
  };
};

export type AccountBootstrap = {
  view: 'account';
  toolbar: ToolbarConfig;
  connected: boolean;
  profileError: boolean;
  profile: null | {
    name: string;
    email: string;
    status: string;
    paymentMethod: string;
  };
  couriers: Array<{ code: string; name: string }>;
  termsUrl: string;
  privacyUrl: string;
  dashboardUrl: string;
  i18n: {
    refresh?: string;
    credentialsHelp?: string;
    couriersEnabled?: string;
    enabledCouriers: string;
    connection: string;
    setupKey: string;
    setupKeyPlaceholder: string;
    connect: string;
    updateConnection: string;
    linkedAccount: string;
    credentialsTitle: string;
    privacyTitle: string;
    credentialsSteps: string[];
    connecting: string;
    disconnect: string;
    disconnecting: string;
    disconnectConfirm: string;
    accountUnavailable: string;
    connectedUnavailable: string;
    enterSetupKey: string;
    connectionFailed: string;
    disconnectFailed: string;
    agreementPrefix: string;
    terms: string;
    agreementAnd: string;
    privacy: string;
  };
};

export type CouriersBootstrap = {
  view: 'couriers';
  toolbar: ToolbarConfig;
  i18n: Partial<Record<string, string>> & {
    enableAll: string;
    disableAll: string;
    loading: string;
    noCouriers: string;
    loadFailed: string;
    saveFailed: string;
    count: string;
    serviceCount?: string;
    enableCourier?: string;
    enableService?: string;
    allServices?: string;
    unavailable?: string;
    retry?: string;
  };
};

export type Warehouse = {
  id: number;
  name: string;
  phone: string;
  address: string;
  address_2: string;
  city: string;
  country: string;
  state: string;
  sub_district_id: number;
  sub_district_name: string;
  zip_code: string;
  latitude: string;
  longitude: string;
  is_default: boolean;
  is_active: boolean;
};

export type WarehouseData = { locations: Warehouse[]; customCount: number; customLimit: number };

export type WarehouseBootstrap = {
  view: 'warehouse';
  toolbar: ToolbarConfig;
  data: WarehouseData;
  map: MapProviderConfigInput;
  i18n: Record<string, string>;
};

export type SettingsAppBootstrap =
  | WarehouseBootstrap
  | SettingsBootstrap
  | TechnicalBootstrap
  | TrackingBootstrap
  | AccountBootstrap
  | CouriersBootstrap;

export type SettingsGroup = {
  label: string;
  items: SettingItem[];
};

export type SettingsBootstrap = {
  view: 'root';
  toolbar: ToolbarConfig;
  mode: 'configured' | 'unconfigured';
  groups?: SettingsGroup[];
  productAlert?: {
    title: string;
    description: string;
    href: string;
    status: string;
    tone: 'ready' | 'warning';
  };
  toggles?: {
    insurance: boolean;
    cod: boolean;
  };
  helpUrl: string;
  i18n: {
    setupKey: string;
    setupKeyPlaceholder: string;
    connect: string;
    connecting: string;
    howToConnect: string;
    enterSetupKey: string;
    connectionFailed: string;
    saveFailed: string;
    internationalInsurance?: string;
    domesticInsurance?: string;
    comingSoon?: string;
    clearDataOnUninstall?: string;
    clearDataUnavailable?: string;
  };
};
import type { ToolbarConfig } from '$lib/ui/toolbar';
