<script lang="ts">
    import { kiriof_money_format } from "$lib/wordpress/money";
    import { Combobox } from "@yan-ad/woopify";

    export type CourierOption = {
        courier?: string;
        service?: string;
        service_code: string;
        service_name: string;
        price?: string;
        raw_price?: number;
        disabled?: boolean;
    };

    let {
        value,
        options,
        disabled = false,
        placeholder,
        selectedLabel,
        onChange,
    }: {
        value: string;
        options: CourierOption[];
        disabled?: boolean;
        placeholder: string;
        selectedLabel: (option: CourierOption) => string;
        onChange: (value: string) => void;
    } = $props();

    const comboboxOptions = $derived(
        options.map((option) => {
            const formattedPrice = kiriof_money_format(
                option.raw_price ?? option.price,
            );
            const price =
                (option.raw_price === null || option.raw_price === undefined) &&
                formattedPrice === "—"
                    ? (option.price ?? "—")
                    : formattedPrice;

            return {
                value: `${option.service_code}|${option.service_name}`,
                label: `${selectedLabel(option)} — ${price}`,
                disabled: option.disabled,
            };
        }),
    );
</script>

<Combobox
    bind:value
    options={comboboxOptions}
    {placeholder}
    {disabled}
    accessibilityLabel={placeholder}
    emptyMessage="No courier option found."
    onchange={() => onChange(value)}
/>
