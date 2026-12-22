# Sharing the checkout delivery pin

Classic checkout only. These hooks let another shipping integration exchange the
buyer's coordinates so one pin can serve both. They do not merge two maps by
themselves: the other integration has to listen, send, and hide its own picker.

## Browser events (on `document.body`)

| Event | Direction | `detail` |
| --- | --- | --- |
| `kiriof:pin-ready` | sent once when the pin starts | `{ scope, coordinates }` |
| `kiriof:pin-changed` | sent when the point changes | `{ scope, coordinates }` |
| `kiriof:set-pin` | received | `{ coordinates, scope? }` |

`scope` is `billing` or `shipping`. `coordinates` is
`{ latitude, longitude }` or `null` (no pin). Invalid coordinates, a
non-Indonesian address, or a `scope` other than the active one are ignored.

A received point is applied to the address showing when it arrives, so send only
points chosen for that address and drop late results for an earlier one.

Listen before the checkout scripts run, or wait for `kiriof:pin-ready`; a
`kiriof:set-pin` sent earlier is lost.

```js
document.body.addEventListener('kiriof:pin-changed', ({ detail }) => {
  otherMap.show(detail.coordinates);
});
otherMap.onSelect((point) => {
  document.body.dispatchEvent(
    new CustomEvent('kiriof:set-pin', { detail: { coordinates: point } }),
  );
});
```

## PHP

- `kiriof_checkout_pin_saved` (action): `$coordinates` (array or `null`), `$scope`.
  Runs after a pin is stored for an Indonesian address.
- `kiriof_checkout_initial_pin` (filter): `null`, `$scope`. Return
  `array( 'latitude' => ..., 'longitude' => ... )` to prefill a buyer who has no
  pin. Ignored once the buyer has set or removed one.

A received point follows the same validation, saving, and coverage rules as a
point picked on the map.
