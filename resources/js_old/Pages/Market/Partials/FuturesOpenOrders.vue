<script>
import Template from '{Template}/Web/Pages/Market/Partials/FuturesOpenOrders.template'
import {math_formatter} from "@/Functions/Math";

export default Template({
    props: {
        market: Object,
        tab: { type: String, default: 'positions' },
    },
    data() {
        return {
            openOrdersInterval: null,
            limitOrdersInterval: null,
            limit: 20,
            activeTab: 'positions', // 'positions' or 'orders'
        }
    },
    mounted() {

        this.activeTab = this.tab;

        if(this.$page.props.user) {
            this.fetchFuturesOpenOrders();
            this.fetchFuturesOpenLimitOrders();

            this.openFuturesOrdersInterval = setInterval(() => {
                this.fetchFuturesOpenOrders();
            }, 2000);

            this.limitOrdersInterval = setInterval(() => {
                this.fetchFuturesOpenLimitOrders();
            }, 2000);
        }
    },
    beforeDestroy: function(){
        clearInterval(this.openFuturesOrdersInterval);
        clearInterval(this.limitOrdersInterval);
    },
    computed: {
        futuresOrders: function () {
            // Get all positions (null market means all pairs)
            const allPositions = this.$store.getters.getFuturesOpenOrders(null);
            if (!allPositions || !allPositions.length) return [];
            return _.take(_.orderBy(allPositions, 'created_at', 'desc'), this.limit);
        },
        futuresPositions: function () {
            // Get all positions (null market means all pairs)
            const allPositions = this.$store.getters.getFuturesOpenOrders(null);
            if (!allPositions || !allPositions.length) return [];
            return _.take(_.orderBy(allPositions, 'created_at', 'desc'), this.limit);
        },
        futuresLimitOrders: function () {
            // Get all limit orders (null market means all pairs)
            const allOrders = this.$store.getters.getFuturesOpenLimitOrders(null);
            if (!allOrders || !allOrders.length) return [];
            return _.take(_.orderBy(allOrders, 'created_at', 'desc'), this.limit);
        },
        positionsCount: function () {
            const positions = this.$store.getters.getFuturesOpenOrders(null);
            return positions && positions.length ? positions.length : 0;
        },
        limitOrdersCount: function () {
            const orders = this.$store.getters.getFuturesOpenLimitOrders(null);
            return orders && orders.length ? orders.length : 0;
        },
    },
    methods: {
        humanizeCountdown(startAtStr) {
            // startAtStr format 'Y-m-d H:i:s' UTC server time assumed
            const start = new Date(startAtStr.replace(' ', 'T') + 'Z');
            const now = new Date();
            const diffMs = start.getTime() - now.getTime();
            if (diffMs <= 0) return this.$t('starting now');
            const sec = Math.floor(diffMs / 1000);
            const h = Math.floor(sec / 3600);
            const m = Math.floor((sec % 3600) / 60);
            const s = sec % 60;
            const pad = (n) => n.toString().padStart(2, '0');
            if (h > 0) return `${h}:${pad(m)}:${pad(s)}`;
            return `${m}:${pad(s)}`;
        },
        isTimelineActive(order) {
            return order.status == 'active';
        },
        humanizeEndsCountdown(order) {

            // Compute remaining time until auto-close
            const enabled = !!(this.$page && this.$page.props && this.$page.props.futuresTimeframeEnabled);
            if (!enabled) return null;
            if (!order || order.status !== 'active') return null;
            const total = Number(order.timeframe_seconds ?? order.timeframeSeconds ?? 0);
            if (!total || total <= 0) return null;
            const activatedAt = order.start_at;
            if (!activatedAt) return null;
            const activated = new Date(String(activatedAt).replace(' ', 'T') + 'Z');
            const now = new Date();
            const elapsed = Math.floor((now.getTime() - activated.getTime()) / 1000);
            let remaining = total - elapsed;
            if (remaining <= 0) remaining = 0;
            const pad = (n) => n.toString().padStart(2, '0');
            if (remaining <= 60) {
                return `${remaining}`; // seconds only
            }
            const m = Math.floor(remaining / 60);
            const s = remaining % 60;
            return `${m}:${pad(s)}`; // minutes:seconds
        },
        cancelOrder(order) {

            let form = {
                'uuid': order.id
            };

            let formRoute = this.route('orders.api.cancel');

            formRoute = this.route('orders.api.futures.cancel');

            axios.post(formRoute, form).then((response) => {
                this.$toast.open(this.$t('Order cancelled'));
            }).catch(error => {

            });
        },
        setActiveTab(tab) {
            this.activeTab = tab;
        },
        fetchFuturesOpenOrders() {
            // Pass null to fetch all positions for all pairs
            this.$store.dispatch('fetchFuturesOpenOrders', {market: null, route: this.route('orders.api.futures.open')});
        },
        fetchFuturesOpenLimitOrders() {
            // Pass null to fetch all limit orders for all pairs
            this.$store.dispatch('fetchFuturesOpenLimitOrders', {market: null, route: this.route('orders.api.futures.orders')});
        },
        decimal_format(value, decimal, type = '') {

            let formatted = math_formatter(value, decimal);

            if(type == "fiat") {
                formatted = numeral(formatted).format('0,0.00');
            }

            return formatted;
        },
    },
    watch: {
        tab: function (type) {
            this.activeTab = type;
        },
    }
})
</script>
