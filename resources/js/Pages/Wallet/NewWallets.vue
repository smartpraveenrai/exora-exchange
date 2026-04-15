<script>
import Template from '{Template}/Web/Pages/Wallet/NewWallets.template'
import AppLayout from '@/Layouts/AppLayout'
import SimplePie from '@/Components/Charts/SimplePie'
import WalletOverview from '@/Components/WalletOverview.vue'
export default Template({
    components: { AppLayout, SimplePie, WalletOverview},
    mounted() {
        try {
            const wallets = this.$store.getters.getWallets;
            if (!wallets || !wallets.length) {
                this.$store.dispatch('fetchWallets', this.route('wallets.index'));
            }
        } catch (e) {}
    },
    computed: {
        wallets() {
            return (this.$store && this.$store.getters && this.$store.getters.getWallets) ? this.$store.getters.getWallets : [];
        },
        totalBalanceUSD() {
            if (!this.wallets || !this.wallets.length) return 0;
            return this.wallets.reduce((sum, w) => sum + parseFloat((parseFloat(w.balance_in_wallet_usd) + parseFloat(w.balance_in_trade_usd)) || 0), 0);
        },
        assetAllocationData() {
            const palette = [
                '#6366F1', '#22C55E', '#F59E0B', '#EF4444', '#06B6D4', '#A855F7', '#84CC16', '#F97316'
            ];
            const map = (this.wallets || []).map(w => {
                const value = parseFloat((parseFloat(w.balance_in_wallet_usd) + parseFloat(w.balance_in_trade_usd)) || 0)
                return {
                    label: w.symbol,
                    symbol: w.symbol,
                    value,
                }
            }).filter(i => i.value > 0)
            .sort((a,b) => b.value - a.value);

            const top = map.slice(0, 6);
            const others = map.slice(6);
            const othersValue = others.reduce((s, i) => s + i.value, 0);
            if (othersValue > 0) {
                top.push({ label: 'Others', symbol: 'Others', value: othersValue })
            }
            return top.map((d, idx) => ({ ...d, color: palette[idx % palette.length] }))
        },
        assetTotalUSD() {
            return this.assetAllocationData.reduce((s, d) => s + d.value, 0)
        }
    }
})
</script>
