<script>
    import AppLayout from '@/Layouts/AppLayout'
    import DeleteUserForm from './DeleteUserForm'
    import JetSectionBorder from '@/Jetstream/SectionBorder'
    import LogoutOtherBrowserSessionsForm from './LogoutOtherBrowserSessionsForm'
    import TwoFactorAuthenticationForm from './TwoFactorAuthenticationForm'
    import UpdatePasswordForm from './UpdatePasswordForm'
    import UpdateProfileInformationForm from './UpdateProfileInformationForm'
    import ProfileInformation from "./ProfileInformation";
    import BankAccounts from "./BankAccounts";
    import Vouchers from "./Vouchers";
    import Template from '{Template}/Web/Pages/Profile/Show.template'
    import SimplePie from '@/Components/Charts/SimplePie'

    export default Template({
        props: ['sessions', 'slug'],
        data() {
            return {
                tabPage: '',
                page : 'info',
            }
        },
        components: {
            AppLayout,
            DeleteUserForm,
            JetSectionBorder,
            LogoutOtherBrowserSessionsForm,
            TwoFactorAuthenticationForm,
            UpdatePasswordForm,
            UpdateProfileInformationForm,
            ProfileInformation,
            BankAccounts,
            Vouchers,
            SimplePie
        },
        mounted() {

            let slug = this.slug;

            if(!this.slug) {
                slug = this.page;
            }

            this.page = slug;
            this.tabPage = slug;

            // Fetch wallets for overview if not loaded yet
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
            firstCryptoSymbol() {
                const crypto = (this.wallets || []).find(w => w.type !== 'fiat');
                return crypto ? crypto.symbol : null;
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

                // top 6 and others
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
        },
        methods: {
            setPage(page, external = false) {

                if(external) {
                    return this.$inertia.visit(this.route(page, {'lite': 1}));
                }

                this.$inertia.visit(this.route('profile.show', {'slug': page, 'lite': 1}));
            },
            setTabPage() {

                if(this.tabPage == "api_tokens") {
                    this.$inertia.visit(this.route('api-tokens.index'));

                } else if(this.tabPage == "kyc") {
                    this.$inertia.visit(this.route(this.tabPage));
                } else {
                    this.$inertia.visit(this.route('profile.show', this.tabPage));
                }
            }
        }
    });
</script>
