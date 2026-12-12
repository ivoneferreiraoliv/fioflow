type Reference = {
    name: string;
    color: string | null;
    unit: string;
    presentation_name?: string | null;
    quantity_per_package?: string | null;
    price_per_package?: string | null;
    purchased_quantity?: string;
    paid_amount?: string;
};

const formatMoney = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

export function materialLabel(material: Reference) {
    const unit = material.unit === 'unit' ? 'un.' : material.unit;
    const name = [material.name, material.color].filter(Boolean).join(' — ');
    if (material.quantity_per_package && material.price_per_package !== null && material.price_per_package !== undefined) {
        return `${name} · ${Number(material.quantity_per_package)} ${unit} · ${formatMoney.format(Number(material.price_per_package))}/${material.presentation_name}`;
    }
    return material.purchased_quantity && material.paid_amount
        ? `${name} · referência anterior: ${Number(material.purchased_quantity)} ${unit} por ${formatMoney.format(Number(material.paid_amount))}`
        : name;
}
