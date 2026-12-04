// The item editor of the quote form.
//
// It keeps the rows the worker is typing and shows a preview of the totals.
// The preview is only that: the server parses every price and computes the
// real totals, in centavos, when the form is saved. Nothing computed here is
// sent.

const AMOUNT = /^(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?$/;

// "1,250.50" → 125050. Integer centavos, never a float. Mirrors
// App\Support\Money::tryParse.
function centavos(text) {
    const match = AMOUNT.exec(String(text).replace(/\s/g, '').replace(/^\$/, ''));

    if (!match) {
        return null;
    }

    return Number(match[1].replace(/,/g, '')) * 100 + Number((match[2] || '').padEnd(2, '0'));
}

export default () => ({
    items: [],
    errors: {},
    depositPercent: '50',
    nextKey: 0,

    init() {
        const data = this.$el.dataset;

        this.errors = JSON.parse(data.errors || '{}');
        this.depositPercent = data.depositPercent || '50';
        this.items = JSON.parse(data.items || '[]').map((item) => ({ ...item, key: this.nextKey++ }));

        if (this.items.length === 0) {
            this.add();
        }
    },

    add() {
        this.items.push({ key: this.nextKey++, description: '', kind: 'labor', quantity: '1', unit_price: '' });
    },

    remove(index) {
        this.items.splice(index, 1);
        // Server errors are tied to row numbers that no longer match.
        this.errors = {};

        if (this.items.length === 0) {
            this.add();
        }
    },

    name(index, field) {
        return `items[${index}][${field}]`;
    },

    id(index, field) {
        return `item-${index}-${field}`;
    },

    error(index, field) {
        return this.errors[`${index}.${field}`] || '';
    },

    lineTotal(item) {
        const price = centavos(item.unit_price);
        const quantity = /^\d+$/.test(String(item.quantity).trim()) ? Number(item.quantity) : null;

        return price === null || quantity === null ? null : price * quantity;
    },

    total() {
        return this.items.reduce((sum, item) => sum + (this.lineTotal(item) ?? 0), 0);
    },

    // Half-up to the centavo, as App\Support\Money::percentage does.
    deposit() {
        const percent = /^\d+$/.test(String(this.depositPercent).trim()) ? Number(this.depositPercent) : null;

        return percent === null || percent < 1 || percent > 99
            ? null
            : Math.floor((this.total() * percent + 50) / 100);
    },

    balance() {
        const deposit = this.deposit();

        return deposit === null ? null : this.total() - deposit;
    },

    format(amount) {
        if (amount === null) {
            return '—';
        }

        const pesos = String(Math.floor(amount / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');

        return `$${pesos}.${String(amount % 100).padStart(2, '0')}`;
    },
});
