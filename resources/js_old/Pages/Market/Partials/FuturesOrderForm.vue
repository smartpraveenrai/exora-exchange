<script>
import Template from '{Template}/Web/Pages/Market/Partials/FuturesOrderForm.template'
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
        fee: String,
        futuresTimeframeEnabled: { type: Boolean, default: false }
    },
    data() {
        return {
            balanceBuyError: false,
            balanceSellError: false,
            openForm: false,
            leverage: 25,
            balance: 0,
            orderType: 'limit',
            bid: {
                price: 0,
                quantity: 0,
                type: 'limit',
                side: 'buy',
                trigger_price: 0,
                total: 0,
                enable_tp_sl: false,
                take_profit_price: 0,
                stop_loss_price: 0,
            },
            ask: {
                price: 0,
                quantity: 0,
                type: 'limit',
                side: 'sell',
                trigger_price: 0,
                total: 0,
                enable_tp_sl: false,
                take_profit_price: 0,
                stop_loss_price: 0,
            },
            leverageSlider: {
                min: 1,
                max: 125,
                interval: 1,
                value: 1,
                formatter: '{value}%',
                disabled: false,
                adsorb: false,
                marks: [1, 125]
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
            timeframeSeconds: 60,
            timelineSlots: [],
            selectedTimelineStart: null,
        }
    },
    mounted() {

        /*
        Order click event listener
         */
        this.$worker.$on('place-order', (data) => {

            // Set price
            if(this.orderType != "market") {
                this.bid.price = this.decimal_format(data.order.price, this.market.quote_precision);
                this.ask.price = this.decimal_format(data.order.price, this.market.quote_precision);
            }

            if(data.order.quantity > this.tradeMaxBuy) {
                this.bid.quantity = this.decimal_format(this.tradeMaxBuy, this.market.base_precision);
            } else {
                this.bid.quantity = this.decimal_format(data.order.quantity, this.market.base_precision);
            }

            if(this.activeTab == "sell") {

                let balance = this.baseWallet ? this.baseWallet.balance_in_trade : 0;

                if(parseFloat(balance) < parseFloat(data.order.quantity)) {
                    this.ask.quantity = this.decimal_format(balance, this.market.base_precision);
                } else {
                    this.ask.quantity = this.decimal_format(data.order.quantity, this.market.base_precision);
                }

            }

            setTimeout(() => {
                this.changeBuySlider()
            }, 3000);
        })

        if(_.isEmpty(this.wallets) && this.$page.props.user) {
            this.$store.dispatch('fetchWallets', this.route('wallets.index'));
        }

        if(this.$page.props.user) {
            this.buySlider.disabled = false;
            this.sellSlider.disabled = false;
        }

        // Default to market, but allow limit orders
        this.orderType = 'market';

        this.bid.price = this.market.last;
        this.ask.price = this.market.last;

        // Build initial timeline slots only when enable
        if (this.futuresTimeframeEnabled) {
            this.rebuildTimelines();
        }
    },

    computed: {
        ...mapGetters({
            wallets: 'getWallets'
        }),
        market_stats: function () {
            return this.$store.getters.getMarket(this.market.name) ?? this.market;
        },
        baseWallet: function () {
            if(this.$store.getters.getUser) {
                return this.$store.getters.getWallet(this.market.base_currency);
            }
        },
        quoteWallet: function () {
            if(this.$store.getters.getUser) {
                return this.$store.getters.getWallet(this.market.quote_currency);
            }
        },
        tradeMaxBuy: function () {

            if(!this.bid.price || this.bid.price == 0) return 0;

            let balance = this.quoteWallet ? this.quoteWallet.balance_in_trade : 0;

            let availableAmount = balance / this.bid.price;

            let feeInAmount = ((this.fee / 100) * balance) / this.bid.price;

            return math_formatter(availableAmount - feeInAmount, this.market.base_precision);
        },
        estimateBidFee: function () {

            if(!this.bid.quantity || this.bid.quantity == 0) return 0;

            return math_formatter((this.fee / 100) * this.bid.total, 8);
        },
        estimateAskFee: function () {

            if(!this.ask.quantity || this.ask.quantity == 0) return 0;

            return math_formatter((this.ask.total) * (this.fee / 100), 8);
        },
    },
    methods: {
        serverNow() {
            // Use client time; could be enhanced to sync with server
            return new Date();
        },
        alignToTimeframe(date, seconds) {
            const t = Math.ceil(date.getTime() / 1000);
            const aligned = Math.ceil(t / seconds) * seconds; // next boundary
            return aligned * 1000;
        },
        rebuildTimelines(side) {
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
        onTimelineChange(side) {
            // can validate selection if needed
        },
        scheduleOrSend(side, formRoute, payload) {
            // If timeframe feature is disabled, send immediately
            if (!this.futuresTimeframeEnabled) {
                return axios.post(formRoute, payload);
            }
            // Returns a promise that resolves/rejects like axios.post
            const now = this.serverNow().getTime();
            const start = parseInt(this.selectedTimelineStart || 0);
            const delayMs = start - now;
            // Send immediately if start is within 500ms or past
            if (!start || delayMs <= 500) {
                return axios.post(formRoute, payload);
            }
            // Inform user it's scheduled
            this.$toast.info(this.$t('Order scheduled for timeline'));
            return axios.post(formRoute, payload);
        },
        placeBuyOrder() {

            this.buyErrorField = false;

            // Ensure timeline is selected when feature enabled
            if (this.futuresTimeframeEnabled && !this.selectedTimelineStart) {
                this.rebuildTimelines('buy');
            }

            if(!this.bid.quantity || this.bid.quantity == 0) {
                this.buyErrorField = 'quantity';
            }

            if((!this.bid.price || this.bid.price == 0) && this.orderType != "market") {
                this.buyErrorField = 'price';
            }

            // Validate TP/SL if enabled
            if(this.bid.enable_tp_sl) {
                const entryPrice = this.orderType == "market" ? this.market.last : this.bid.price;

                if(this.bid.take_profit_price && this.bid.take_profit_price > 0) {
                    // Long: TP must be above entry price
                    if(parseFloat(this.bid.take_profit_price) <= parseFloat(entryPrice)) {
                        this.buyErrorField = 'take_profit_price';
                        this.$toast.error(this.$t('Take Profit must be above entry price for Long positions'));
                        return;
                    }
                }

                if(this.bid.stop_loss_price && this.bid.stop_loss_price > 0) {
                    // Long: SL must be below entry price
                    if(parseFloat(this.bid.stop_loss_price) >= parseFloat(entryPrice)) {
                        this.buyErrorField = 'stop_loss_price';
                        this.$toast.error(this.$t('Stop Loss must be below entry price for Long positions'));
                        return;
                    }
                }

                // Validate TP > SL for Long
                if(this.bid.take_profit_price && this.bid.stop_loss_price &&
                   this.bid.take_profit_price > 0 && this.bid.stop_loss_price > 0) {
                    if(parseFloat(this.bid.take_profit_price) <= parseFloat(this.bid.stop_loss_price)) {
                        this.buyErrorField = 'take_profit_price';
                        this.$toast.error(this.$t('Take Profit must be above Stop Loss price'));
                        return;
                    }
                }
            }

            if(this.buyErrorField) return;

            if(this.placingBuyOrder) return;

            this.buyErrorField = null;
            this.sellErrorField = null;
            this.placingBuyOrder = true;

            if(!this.$page.props.user) {
                return this.$inertia.visit(this.route('login'));
            }

            this.bid.market = this.market.name;
            this.bid.type = this.orderType;

            let formRoute = this.route('orders.store');

            this.bid.leverage = this.leverage;
            this.bid.balance = this.balance;
            formRoute = this.route('futures.store');

            // For market orders, use quoteQuantity (size in quote currency)
            // For limit orders, use quantity (size in base currency) and price
            if(this.bid.type == "market") {
                this.bid.quoteQuantity = this.bid.quantity;
                delete this.bid.price; // Market orders don't need price
            } else {
                // Limit order: use quantity and price
                delete this.bid.quoteQuantity;
            }
            if (this.futuresTimeframeEnabled) {
                this.bid.timeframeSeconds = this.timeframeSeconds;
            } else {
                delete this.bid.timeframeSeconds;
            }

            const payload = {...this.bid};
            if (this.futuresTimeframeEnabled && this.selectedTimelineStart) {
                payload.startAt = this.selectedTimelineStart; // ms timestamp
            }
            // Include TP/SL if enabled
            if (this.bid.enable_tp_sl) {
                payload.enable_tp_sl = true;
                if (this.bid.take_profit_price && this.bid.take_profit_price > 0) {
                    payload.take_profit_price = this.bid.take_profit_price;
                }
                if (this.bid.stop_loss_price && this.bid.stop_loss_price > 0) {
                    payload.stop_loss_price = this.bid.stop_loss_price;
                }
            }
            this.scheduleOrSend('buy', formRoute, payload).then(() => {
                this.placingBuyOrder = false;
                this.$toast.success(this.$t("Order Created"));
                this.$store.dispatch('fetchOpenOrders', { market: this.market.name, route: this.route('orders.api.open') });

                this.clearForm();
            }).catch(error => {
                this.placingBuyOrder = false;
                if (error && error.response && error.response.data && error.response.data.errors) {
                    _.each(error.response.data.errors, (field, key) => {

                        if(key == "quoteQuantity") key = "quantity";

                        this.buyErrorField = key;
                        this.$toast.error(field[0]);
                    });
                }
            });
        },
        placeSellOrder() {

            this.sellErrorField = false;

            if(!this.ask.quantity || this.ask.quantity == 0) {
                this.sellErrorField = 'quantity';
            }


            if((!this.ask.price || this.ask.price == 0) && this.orderType != "market") {
                this.sellErrorField = 'price';
            }

            // Validate TP/SL if enabled
            if(this.ask.enable_tp_sl) {
                const entryPrice = this.orderType == "market" ? this.market.last : this.ask.price;

                if(this.ask.take_profit_price && this.ask.take_profit_price > 0) {
                    // Short: TP must be below entry price
                    if(parseFloat(this.ask.take_profit_price) >= parseFloat(entryPrice)) {
                        this.sellErrorField = 'take_profit_price';
                        this.$toast.error(this.$t('Take Profit must be below entry price for Short positions'));
                        return;
                    }
                }

                if(this.ask.stop_loss_price && this.ask.stop_loss_price > 0) {
                    // Short: SL must be above entry price
                    if(parseFloat(this.ask.stop_loss_price) <= parseFloat(entryPrice)) {
                        this.sellErrorField = 'stop_loss_price';
                        this.$toast.error(this.$t('Stop Loss must be above entry price for Short positions'));
                        return;
                    }
                }

                // Validate SL > TP for Short
                if(this.ask.take_profit_price && this.ask.stop_loss_price &&
                   this.ask.take_profit_price > 0 && this.ask.stop_loss_price > 0) {
                    if(parseFloat(this.ask.stop_loss_price) <= parseFloat(this.ask.take_profit_price)) {
                        this.sellErrorField = 'stop_loss_price';
                        this.$toast.error(this.$t('Stop Loss must be above Take Profit price'));
                        return;
                    }
                }
            }

            if(this.sellErrorField) return;

            if(this.placingSellOrder) return;

            this.placingSellOrder = true;
            this.buyErrorField = null;
            this.sellErrorField = null;

            if(!this.$page.props.user) {
                return this.$inertia.visit(this.route('login'));
            }

            this.ask.market = this.market.name;
            this.ask.type = this.orderType;

            let formRoute = this.route('orders.store');

            this.ask.leverage = this.leverage;
            this.ask.balance = this.balance;
            formRoute = this.route('futures.store');

            // For market orders, use quoteQuantity (size in quote currency)
            // For limit orders, use quantity (size in base currency) and price
            if(this.ask.type == "market") {
                this.ask.quoteQuantity = this.ask.quantity;
                delete this.ask.price; // Market orders don't need price
            } else {
                // Limit order: use quantity and price
                delete this.ask.quoteQuantity;
            }

            if (this.futuresTimeframeEnabled) {
                this.ask.timeframeSeconds = this.timeframeSeconds;
            } else {
                delete this.ask.timeframeSeconds;
            }
            const payload = {...this.ask};
            if (this.futuresTimeframeEnabled && this.selectedTimelineStart) {
                payload.startAt = this.selectedTimelineStart; // ms timestamp
            }
            // Include TP/SL if enabled
            if (this.ask.enable_tp_sl) {
                payload.enable_tp_sl = true;
                if (this.ask.take_profit_price && this.ask.take_profit_price > 0) {
                    payload.take_profit_price = this.ask.take_profit_price;
                }
                if (this.ask.stop_loss_price && this.ask.stop_loss_price > 0) {
                    payload.stop_loss_price = this.ask.stop_loss_price;
                }
            }
            this.scheduleOrSend('sell', formRoute, payload).then(() => {
                this.placingSellOrder = false;
                this.$toast.success(this.$t("Order Created"));
                this.$store.dispatch('fetchOpenOrders', { market: this.market.name, route: this.route('orders.api.open') });

                this.clearForm();
            }).catch(error => {
                this.placingSellOrder = false;
                if (error && error.response && error.response.data && error.response.data.errors) {
                    _.each(error.response.data.errors, (field, key) => {
                        this.sellErrorField = key;
                        this.$toast.error(field[0]);
                    });
                }
            });
        },
        setOrderType(type) {

            if(this.orderType === type) return;

            this.orderType = type;

            this.buySlider.value = 0;
            this.sellSlider.value = 0;

            this.buyErrorField = null;
            this.sellErrorField = null;

            this.clearForm();
        },
        calculateFee(size) {

            if(size == 0) return 0;

            return math_formatter((this.fee / 100) * size, 8);
        },
        multiplier(num1, num2, side, field, precision) {

            if(!num1 || !num2) {

                if (side == "ask") {
                    this.ask.total = 0;
                } else {
                    this.bid.total = 0;
                }

                return;
            }

            let amount = math_formatter((parseFloat(num1) * parseFloat(num2)), precision);

            if(side == "ask") {
                this.ask[field] = amount;
            } else {
                amount = math_formatter((parseFloat(num1) * parseFloat(num2)) + parseFloat((num2 / this.fee) * num1), precision);
                this.bid[field] = amount;
            }
        },
        decimal_format(value, decimal) {
            return math_formatter(value, decimal);
        },
        divider(num1, num2, side, field, precision) {

            if(!num1 || !num2 || num2 == 0) {

                if(side == "ask") {
                    this.ask.total = 0;
                } else {
                    this.bid.total = 0;
                }

                return
            };

            let amount = math_formatter((parseFloat(num1) / parseFloat(num2)) - (this.calculateFee(num1) / num2), precision);

            if(side == "ask") {
                this.ask[field] = amount;
            } else {
                this.bid[field] = amount;
            }
        },
        changeBuySlider(percentage) {

            let balance = this.quoteWallet ? this.quoteWallet.balance_in_trade : 0;

            let amountWithPercentage = math_percentage(balance, percentage);

            this.bid.quantity = math_formatter(amountWithPercentage, this.market.quote_precision);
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

            if(this.activeTab === side) return;

            this.openForm = true;
            this.activeTab = side;

            this.buyErrorField = null;
            this.sellErrorField = null;
            this.clearForm();
        },
        clearForm() {
            this.bid.quantity = 0;
            this.ask.quantity = 0;

            this.buySlider.value = 0;
            this.sellSlider.value = 0;
        },
        setLeverage(value) {
            this.leverage = value;
        }
    },
    watch: {
        orderType: function(type) {
            if(type == 'market') {
                //this.bid.price = '';
                //this.ask.price = '';
            }
        },
        'ask.quantity'(newVal){

            let balance = this.quoteWallet ? this.quoteWallet.balance_in_trade : 0;

            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            //this.multiplier(this.ask.price, this.ask.quantity, 'ask', 'total', this.market.quote_precision)

            if (newVal.includes('.')) {
                this.ask.quantity = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }

            if(this.ask.quantity > parseFloat(balance)) {
                this.sellErrorField = "quantity";
                this.balanceSellError = true;
            } else {
                this.balanceSellError = false;
                this.sellErrorField = null;
            }
        },
        'ask.take_profit_price'(newVal) {
            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            if (newVal.includes('.')) {
                this.ask.take_profit_price = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }
        },
        'ask.stop_loss_price'(newVal) {
            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            if (newVal.includes('.')) {
                this.ask.stop_loss_price = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }
        },
        'ask.price'(newVal){

            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            //this.multiplier(this.ask.price, this.ask.quantity, 'ask', 'total', this.market.quote_precision)

            if (newVal.includes('.')) {
                this.ask.price = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }

            if(parseFloat(newVal) > 0 && this.sellErrorField == 'price') {
                this.sellErrorField = '';
            }
        },
        'bid.take_profit_price'(newVal) {
            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            if (newVal.includes('.')) {
                this.bid.take_profit_price = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }
        },
        'bid.stop_loss_price'(newVal) {
            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            if (newVal.includes('.')) {
                this.bid.stop_loss_price = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }
        },
        'bid.quantity'(newVal){

            let balance = this.quoteWallet ? this.quoteWallet.balance_in_trade : 0;

            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            //this.multiplier(this.bid.price, this.bid.quantity, 'bid', 'total', this.market.quote_precision)

            if (newVal.includes('.')) {
                this.bid.quantity = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }

            if (this.bid.quantity > parseFloat(balance)) {
                this.buyErrorField = "quantity";
                this.balanceBuyError = true;
            } else {
                this.balanceBuyError = false;
                this.buyErrorField = null;
            }
        },
        'bid.price'(newVal){

            newVal = newVal.toString();

            if(newVal.charAt(0) === '.') {
                return;
            }

            //this.multiplier(this.bid.price, this.bid.quantity, 'bid', 'total', this.market.quote_precision)

            if (newVal.includes('.')) {
                this.bid.price = newVal.split('.')[0] + '.' + newVal.split('.')[1].slice(0, this.market.quote_precision)
            }

            if(parseFloat(newVal) > 0 && this.buyErrorField == 'price') {
                this.buyErrorField = '';
            }
        },
    }
})
</script>
