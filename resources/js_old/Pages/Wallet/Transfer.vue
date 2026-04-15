<script>
import Template from '{Template}/Web/Pages/Wallet/Transfer.template'
import AppLayout from '@/Layouts/AppLayout'
import TextUserInputBadge from "@/Jetstream/TextUserInputBadge";
import JetDialogModal from '@/Jetstream/DialogModal'
import JetSecondaryButton from '@/Jetstream/SecondaryButton'
import JetButton from '@/Jetstream/Button'
import { math_percentage, math_formatter } from '@/Functions/Math'
import WalletOverview from '@/Components/WalletOverview.vue'


export default Template({
    components: {
        AppLayout,
        TextUserInputBadge,
        JetDialogModal,
        JetSecondaryButton,
        JetButton,
        WalletOverview
    },
    props: {
        currencies: Object,
        transferCommissionPercent: {
            type: [Number, String],
            default: 0,
        },
    },
    data() {
        return {
            processing: false,
            processing_balance: false,
            showCommissionModal: false,
            form: {
                amount: null,
                currency_id: null,
                direction: 'to_trade', // to_trade | to_funding
            },
            error: null,
            balance: '0.00',
        }
    },
    computed: {
        currencyOptions: function () {
            return _.map(this.currencies, (c) => c);
        },
        currentCurrencyLabel: function() {
            const c = this.currencies[this.form.currency_id];
            return c ? c.name : '';
        },
        balanceType: function () {
            return this.form.direction === 'to_trade' ? 'account' : 'trade';
        },
        commissionPercent() {
            const p = parseFloat(this.transferCommissionPercent || 0);
            return isNaN(p) ? 0 : p;
        },
        isUserExcludedFromTransferFee() {
            return !!(this.$page && this.$page.props && this.$page.props.user && this.$page.props.user.excluded_from_transfer_fee);
        },
        commissionAmount() {
            const amt = parseFloat(this.form.amount || 0);
            if (isNaN(amt) || amt <= 0) return 0;
            return math_percentage(amt, this.commissionPercent);
        },
        commissionAmountFormatted() {
            return math_formatter(this.commissionAmount);
        },
        baselineUsd() {
            const u = this.$page && this.$page.props && this.$page.props.user ? this.$page.props.user : null;
            const v = u && u.first_trading_deposit_usd != null ? parseFloat(u.first_trading_deposit_usd) : 0;
            return isNaN(v) ? 0 : v;
        },
        cumulativeEarningsUsd() {
            const u = this.$page && this.$page.props && this.$page.props.user ? this.$page.props.user : null;
            const v = u && u.cumulative_earnings_usd != null ? parseFloat(u.cumulative_earnings_usd) : 0;
            return isNaN(v) ? 0 : v;
        },
        remainingToWaiveUsd() {
            if (!this.baselineUsd || this.isUserExcludedFromTransferFee) return 0;
            const threshold = this.baselineUsd;
            const remaining = threshold - this.cumulativeEarningsUsd;
            return remaining > 0 ? remaining : 0;
        },
        remainingToWaiveUsdFormatted() {
            // show 2 decimals for USD-like display
            try {
                return Number(this.remainingToWaiveUsd).toLocaleString(undefined, { maximumFractionDigits: 2, minimumFractionDigits: 2 });
            } catch (e) {
                return math_formatter(this.remainingToWaiveUsd);
            }
        }
    },
    methods: {
        onCurrencyChange() {
            this.loadBalance();
        },
        swapDirection() {
            this.form.direction = this.form.direction === 'to_trade' ? 'to_funding' : 'to_trade';
            this.loadBalance();
        },
        loadBalance() {
            if(!this.form.currency_id) return;
            if(this.processing_balance) return;
            this.processing_balance = true;
            axios.get(this.route('wallets.api.getBalance'), {
                params: {
                    currency: this.form.currency_id,
                    type: this.balanceType,
                }
            }).then((res) => {
                this.processing_balance = false;
                if(res.data && res.data.success) {
                    this.balance = res.data.balance;
                }
            }).catch(() => {
                this.processing_balance = false;
            });
        },
        injectBalance() {
            this.form.amount = this.balance;
        },
        setMaxAmount() {
            this.form.amount = this.balance === 0 ? 0 : this.balance;
        },
        handleInput($event) {
            let keyCode = ($event.keyCode ? $event.keyCode : $event.which);
            if ((keyCode < 48 || keyCode > 57) && (keyCode !== 46 || this.form.amount.toString().indexOf('.') != -1)) {
                $event.preventDefault();
            }
            if(this.form.amount != null && this.form.amount.toString().indexOf('.')>-1 && (this.form.amount.toString().split('.')[1].length >= 18)){
                $event.preventDefault();
            }
        },
        clearInput($event) {
            let field = this.form.amount.toString();

            if(field.charAt(0) == '.') {
                this.form.amount = 0;
                return;
            }

            if (/^0+\.\d+/.test( field )) {
                this.form.amount = field.replace(/^0+/, '0');
            }

            if (/^0+\d+/.test( field )) {
                this.form.amount = field.replace(/^0+/, '');
            }
        },
        submitTransfer() {
            if(!this.$page.props.user) return;
            if(!this.form.currency_id || !this.form.amount || this.processing) return;

            // If transferring from Funding to Account (to_trade), and commission applies, and user not excluded, show confirm modal
            const shouldShowCommissionModal = this.form.direction === 'to_funding' && this.commissionPercent > 0 && !this.isUserExcludedFromTransferFee;
            if (shouldShowCommissionModal) {
                this.showCommissionModal = true;
                return;
            }

            this._performTransfer();
        },
        _performTransfer() {
            this.processing = true;
            axios.post(this.route('wallets.api.transfer'), this.form).then((response) => {
                this.processing = false;
                this.$toast.success(this.$t('Transfer completed'));
                // Clear amount field after successful transfer
                this.form.amount = null;
                this.loadBalance();
            }).catch((error) => {
                this.processing = false;
                if(error.response && error.response.data) {
                    if(error.response.data.message) {
                        this.$toast.error(error.response.data.message);
                    }
                    if(error.response.data.errors) {
                        _.each(error.response.data.errors, (field) => {
                            this.$toast.error(field[0]);
                        })
                    }
                }
            })
        },
        confirmCommissionAgree() {
            this.showCommissionModal = false;
            this._performTransfer();
        },
        cancelCommission() {
            this.showCommissionModal = false;
        }
    }
})
</script>
