/** Supply only the native dialog operations Happy DOM does not implement. */
export function installNativeDialog(window: any): void {
  Object.defineProperties(window.HTMLDialogElement.prototype, {
    showModal: {
      configurable: true,
      value(this: HTMLDialogElement) {
        this.setAttribute('open', '');
        this.querySelector<HTMLElement>('[autofocus], button, input, select, textarea, [tabindex]')?.focus();
      },
    },
    close: {
      configurable: true,
      value(this: HTMLDialogElement) {
        if (!this.hasAttribute('open')) return;
        this.removeAttribute('open');
        queueMicrotask(() => this.dispatchEvent(new window.Event('close')));
      },
    },
  });
}

/** Escape's browser default action, after the cancel event can be prevented. */
export function escapeNativeDialog(dialog: any): void {
  const window = dialog.ownerDocument.defaultView;
  if (dialog.dispatchEvent(new window.Event('cancel', { cancelable: true }))) dialog.close();
}
