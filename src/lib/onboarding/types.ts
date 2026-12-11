import type { Courier } from '$lib/couriers/selection';
import type { MapProviderConfigInput } from '../../buyer/map/config';

export type OnboardingBootstrap = {
  map?: MapProviderConfigInput & { enabled?: boolean };
  initialStep: OnboardingStep;
  steps: Array<{ key: OnboardingStep; label: string; done: boolean; required?: boolean }>;
  ajaxUrl: string;
  nonce: string;
  shippingUrl: string;
  dashboardUrl?: string;
  helpUrl?: string;
  i18n: {
    optionalTitle?: string;
    optionalDescription?: string;
    optionalLabel?: string;
    checkShipping?: string;
    shippingChecked?: string;
    stepProgress?: string;
    welcomeTitle?: string;
    welcomeDescription?: string;
    setupLabel?: string;
    dialogTitle?: string;
    close?: string;
    completeTitle?: string;
    completeDescription?: string;
    dashboard?: string;
    back: string;
    continue: string;
    finish: string;
    accountRequired: string;
    saveFailed: string;
    networkError: string;
    disconnectConfirm: string;
    disconnectFailed: string;
    subdistrictLoading: string;
    subdistrictNoResults: string;
    subdistrictTypeMore: string;
    subdistrictSearchFailed: string;
    currentLocation: string;
    currentLocationUnavailable: string;
    currentLocationFailed: string;
    shippingAddressRequired: string;
    courierRequired: string;
    shippingPrerequisite: string;
    addressSaved: string;
    accountConnected: string;
    couriersSaved: string;
    shippingLocationsRequired: string;
  };
  account: {
    connected: boolean;
    profileError: boolean;
    profile: null | { name: string; email: string; status: string; paymentMethod: string };
    title: string;
    description: string;
    helpUrl: string;
    i18n: {
      connection: string;
      setupKey: string;
      setupKeyPlaceholder: string;
      findKey: string;
      learnHow: string;
      disconnect: string;
      unavailable: string;
    };
  };
  address: {
    title: string;
    description: string;
    values: Record<string, string>;
    i18n: {
      senderName: string;
      senderPhone: string;
      address: string;
      zipcode: string;
      subdistrict: string;
      searchSubdistrict: string;
      loading?: string;
      actionError?: string;
      retry?: string;
      mapHelp: string;
    };
  };
  couriers: {
    title: string;
    description: string;
    i18n: Partial<Record<string, string>> & {
      enableAll: string;
      loading: string;
      empty: string;
      enabled: string;
      enable: string;
      serviceCount?: string;
      enableCourier?: string;
      enableService?: string;
      allServices?: string;
      unavailable?: string;
      retry?: string;
    };
  };
  products?: {
    title: string;
    description: string;
    ready: boolean;
    total: number;
    incomplete: number;
    settingsUrl: string;
    editorI18n?: Record<string, string>;
    i18n: { openSettings: string; checkAgain: string; ready: string; pending: string; empty: string };
  };
  shipping: {
    title: string;
    description: string;
    shippingReady: boolean;
    locationsReady: boolean;
    settingsUrl: string;
    i18n: {
      methodTitle: string;
      methodDescription: string;
      locationsTitle: string;
      locationsDescription: string;
      help: string;
      openSettings: string;
    };
  };
};

export type OnboardingStep = 'account' | 'address' | 'couriers' | 'shipping' | 'products' | 'complete';
export type OnboardingCourier = Courier;
