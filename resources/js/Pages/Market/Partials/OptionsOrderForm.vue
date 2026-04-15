<script>
import Template from '{Template}/Web/Pages/Market/Partials/OptionsOrderForm.template'
import TextInput from "@/Jetstream/TextInput";
import SelectInput from "@/Jetstream/SelectInput";
import {mapGetters} from "vuex";
import VueSlider from 'vue-slider-component'
import '@/../css/progress-slider/default.css'
import {math_formatter, math_percentage} from "@/Functions/Math";

export default Template({
    components: {
        TextInput,
        SelectInput,
        VueSlider
    },
    props: {
        market: Object,
        fee: String
    },
    data() {
        return {
            openForm: false,
            balance: 0,
            orderType: 'limit',
            balanceError: false,
            bid: {
                type: 1,
                quantity: '',
                side: 'buy',
            },
            ask: {
                type: 1,
                quantity: '',
                side: 'sell',
            },
            buySlider: {
                min: 1,
                max: 100,
                interval: 1,
                value: 1,
                marks: [1, 25, 50, 75, 100],
                formatter: '{value}%',
                disabled: false,
            },
            sellSlider: {
                min: 1,
                max: 100,
                interval: 1,
                value: 1,
                marks: [1, 25, 50, 75, 100],
                formatter: '{value}%',
                disabled: false,
            },
            errors: null,
            placingBuyOrder: false,
            placingSellOrder: false,
            buyErrorField: false,
            sellErrorField: false,
            activeTab: 'buy',
            // Timeline support
            timeframeSeconds: 60,
            timelineSlots: [],
            selectedTimelineStart: null,
        }
    },
    mounted() {

        if(_.isEmpty(this.wallets) && this.$page.props.user) {
            this.$store.dispatch('fetchWallets', this.route('wallets.index'));
        }

        if(this.$page.props.user) {
            this.buySlider.disabled = false;
            this.sellSlider.disabled = false;
        }

        // Ensure initial 1% quantity for buy side if wallet is available
        if (this.$page.props.user && this.quoteWallet) {
            this.changeBuySlider(this.buySlider.value || 1);
        }

        // Initialize timeline slots based on default selection
        this.timeframeSeconds = this.typeToSeconds(this.bid.type);
        this.rebuildTimelines();
    },

    computed: {
        ...mapGetters({
            wallets: 'getWallets'
        }),
        market_stats: function () {
            return this.$store.getters.getMarket(this.market.name) ?? this.market;
        },
        quoteWallet: function () {
            if(this.$store.getters.getUser) {
                return this.$store.getters.getWallet(this.market.quote_currency);
            }
        },
        estimatedReturn: function () {

            let field = this.ask.quantity;
            let type = this.ask.type;
            let expectedReturn = 0;

            if(this.activeTab == "buy") {
                field = this.bid.quantity;
                type = this.bid.type;
            }

            if(field) {

                let percentage = 0;

                if(type == 1) {
                    percentage = 59;
                } else if(type == 2) {
                    percentage = 59;
                } else if(type == 3) {
                    percentage = 59;
                } else if(type == 4) {
                    percentage = 59;
                } else if(type == 5) {
                    percentage = 59;
                }

                expectedReturn = parseFloat(field) + math_percentage(field, percentage);
            }

            return expectedReturn;
        },
        minPositionSize: function () {
            return this.market.opt_min;
        },
        maxPositionSize: function () {
            return this.market.opt_max;
        },
    },
    methods: {
        // Map existing type id to seconds used by timeline
        typeToSeconds(id) {
            switch (Number(id)) {
                case 1: return 60;
                case 2: return 90;
                case 3: return 180;
                case 4: return 300;
                case 5: return 600;
                default: return 60;
            }
        },
        serverNow() {
            return new Date();
        },
        alignToTimeframe(date, seconds) {
            const t = Math.ceil(date.getTime() / 1000);
            const aligned = Math.ceil(t / seconds) * seconds; // next boundary
            return aligned * 1000;
        },
        rebuildTimelines() {
            const seconds = this.timeframeSeconds || 60;
            const now = this.serverNow();
            const startMs = this.alignToTimeframe(now, seconds);
            const slots = [];
            for (let i = 0; i < 10; i++) {
                const s = startMs + i * seconds * 1000;
                const e = s + seconds * 1000;
                const sd = new Date(s);
                const ed = new Date(e);
                const pad = (n) => n.toString().padStart(2, '0');
                const label = `${pad(sd.getHours())}:${pad(sd.getMinutes())}:${pad(sd.getSeconds())} - ${pad(ed.getHours())}:${pad(ed.getMinutes())}:${pad(ed.getSeconds())}`;
                slots.push({ start: s, end: e, label });
            }
            this.timelineSlots = slots;
            if (!this.selectedTimelineStart || this.selectedTimelineStart < now.getTime()) {
                this.selectedTimelineStart = slots[0].start;
            }
        },
        onTimelineChange() {
            // placeholder for any future validation
        },
        scheduleOrSend(side, formRoute, payload) {
            // For now, we just send immediately — backend does not yet schedule
            return axios.post(formRoute, payload);
        },
        placeBuyOrder(side) {

            if(!this.bid.quantity || this.bid.quantity == 0) {
                this.buyErrorField = 'quantity';
            }

            if(this.buyErrorField) return;

            if(this.placingBuyOrder) return;

            this.buyErrorField = null;
            this.sellErrorField = null;
            this.placingBuyOrder = true;

            if(!this.$page.props.user) {
                return this.$inertia.visit(this.route('login'));
            }

            this.bid.side = side;

            this.bid.market = this.market.name;

            // Attach timeframe seconds based on selection and optional startAt
            this.timeframeSeconds = this.typeToSeconds(this.bid.type);
            const payload = { ...this.bid, timeframeSeconds: this.timeframeSeconds };
            if (this.selectedTimelineStart) {
                payload.startAt = this.selectedTimelineStart; // ms timestamp
            }

            let formRoute = this.route('options.store');

            this.scheduleOrSend(side, formRoute, payload).then((response) => {
                this.placingBuyOrder = false;

                if(side == "buy") {
                    this.$toast.success(this.$t("Long Position was opened"));
                } else {
                    this.$toast.error(this.$t("Short Position was opened"));
                }

                this.$store.dispatch('fetchOpenOrders', { market: this.market.name, route: this.route('orders.api.open') });
                this.bid.quantity = null;
            }).catch(error => {

                this.placingBuyOrder = false;

                _.each(error.response.data.errors, (field, key) => {

                    if(key !== 'startAt') {
                        this.buyErrorField = key;
                    }

                    this.$toast.error(field[0]);
                });
            });
        },
        decimal_format(value, decimal) {
            return math_formatter(value, decimal);
        },
        changeBuySlider(percentage) {

            let balance = this.quoteWallet ? this.quoteWallet.balance_in_trade : 0;

            let amountWithPercentage = math_percentage(balance, percentage);

            this.bid.quantity = amountWithPercentage;
        },
        changeSellSlider(percentage) {

            let balance = this.baseWallet ? this.baseWallet.balance_in_trade : 0;

            balance = this.quoteWallet ? this.quoteWallet.balance_in_trade : 0;
            this.ask.quantity = math_formatter(math_percentage(balance, percentage), this.market.base_precision);
        },
        clearInput ($event, side, field) {
            if(this.getFormData(side, field).charAt(0) == '.') {

                if(field == 'balance') {
                    this.balance = 0;
                    return;
                }

                this.setFormData(side, field, 0);
                return;
            }

            this.setFormData(side, field, this.getFormData(side, field).replace(/[^0-9.]/g, ''));

            const firstDotIndex = this.getFormData(side, field).indexOf('.');
            if (firstDotIndex !== -1) {
                this.setFormData(side, field,
                    this.getFormData(side, field).slice(0, firstDotIndex + 1) +
                    this.getFormData(side, field).slice(firstDotIndex + 1).replace(/\./g, '')
                );
            }

            if (/^0+\.\d+/.test(this.getFormData(side, field))) {
                this.setFormData(side, field, this.getFormData(side, field).replace(/^0+/, '0'));
            }

            if (/^0+\d+/.test(this.getFormData(side, field))) {
                this.setFormData(side, field, this.getFormData(side, field).replace(/^0+/, ''));
            }
        },
        getFormData(side, field) {

            if(field == 'balance') {
                return this.balance.toString();
            }

            if(side == 'buy') {
                return this.bid[field].toString();
            }
            return this.ask[field].toString();
        },
        setFormData(side, field, value) {
            if(side == 'buy') {
                this.bid[field] = value;
            }
            this.ask[field] = value;
        },
        setTab(side) {
            this.openForm = true;
            this.activeTab = side;
        },
    },
    watch: {
        'bid.quantity'(newVal){

            let balance = this.quoteWallet ? this.quoteWallet.balance_in_trade : 0;

            newVal = newVal.toString();

            if (newVal.includes('.')) {
                this.bid.quantity = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }

            if(this.bid.quantity > parseFloat(balance)) {
                this.buyErrorField = "quantity";
                this.balanceError = true;
            } else {
                this.buyErrorField = null;
                this.balanceSellError = false;
            }
        },
        // Initialize or re-initialize buy quantity when quote wallet becomes available or changes
        quoteWallet(newVal, oldVal) {
            if (this.$page.props.user && newVal && (this.bid.quantity === '' || this.bid.quantity === null)) {
                this.changeBuySlider(this.buySlider.value || 1);
            }
        },
        'bid.type'(newVal) {
            this.timeframeSeconds = this.typeToSeconds(newVal);
            this.rebuildTimelines();
        },
    }
})
</script>
