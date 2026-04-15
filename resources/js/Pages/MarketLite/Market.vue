<script>
import Template from '{Template}/Web/Pages/MarketLite/Market.template'
import AppLayout from '@/Layouts/AppLayout'
import OrderBook from "@/Pages/Market/Partials/OrderBook";
import TextInput from "@/Jetstream/TextInput";
import TButton from "@/Jetstream/Button";
import MarketStats from "@/Pages/Market/Partials/MarketStats";
import OrderForm from "@/Pages/MarketLite/Partials/OrderForm";
import OpenOrders from "@/Pages/MarketLite/Partials/OpenOrders";
import MarketTrades from "@/Pages/MarketLite/Partials/MarketTrades";
import OrderbookChannel from "@/Store/Channels/Public/Market/OrderbookChannel";
import MarketMixin from '@/Mixins/Market/MarketMixin';
import MarketChannel from "@/Store/Channels/Public/Market/MarketChannel";
import FuturesOrderForm from "@/Pages/Market/Partials/FuturesOrderForm";
import FuturesOpenOrders from "@/Pages/Market/Partials/FuturesOpenOrders";

export default Template({
    components: {
        OrderbookChannel,
        FuturesOrderForm,
        FuturesOpenOrders,
        MarketTrades,
        OrderForm,
        MarketStats,
        TButton,
        TextInput,
        AppLayout,
        OrderBook,
        OpenOrders,
        MarketChannel,
    },
    mixins: [MarketMixin],
    props: {
        fee: String,
        market: Object,
        quotes: [Array, Object],
        futures: Boolean,
        isMobile: Boolean,
        futuresTimeframeEnabled: { type: Boolean, default: false },
        fundingRate: { type: String, default: null },
        fundingIntervalHours: { type: Number, default: 8 },
        nextFundingTime: { type: String, default: null },
        chart: { type: String, default: null },
    },
    data() {
        return {
            chartLoaded: false,
            mobileFirstTab: 'orders',
            activeTheme: '',
            chartIteration: 0,
            orderType: 'limit',
            marketFavorited: false,
            chartScreen: false,
            futuresTab: 'positions',
        }
    },
    beforeDestroy () {
        if (typeof window !== 'undefined') {
            window.removeEventListener('resize', this.onResize, { passive: true })
        }
    },
    computed:{
        chartUrl() {
            let theme = document.getElementById("body").getAttribute("class");

            if(!theme || theme == '')
                theme = "light";

            this.activeTheme = theme;
            let symbol = this.market.data.name;
            let route = false;

            if(this.market.data.chart_enabled == "liquidity") {
                symbol = this.market.data.sanitized_name;
                route = true;
            } else if(this.market.data.chart_enabled == "custom") {
                return "https://s.tradingview.com/widgetembed/?frameElementId=tradingview_c2536&theme=" + (this.activeTheme) + "&symbol=" + (this.market.data.custom_market_path) + "&hide_legend=1&saveimage=0&hidesidetoolbar=1&interval=D&symboledit=1&saveimage=1&toolbarbg=F1F3F6&studies=%5B%5D&hideideas=1&style=1&timezone=Etc%2FUTC&studies_overrides=%7B%7D&overrides=%7B%7D&enabled_features=%5B%5D&disabled_features=%5B%5D&locale=en&utm_medium=widget&utm_campaign=chart&disabled_features=%5B%22use_localstorage_for_settings%22%2C%22hide_left_toolbar_by_default%22%2C%22header_symbol_search%22%2C%22header_saveload%22%2C%22header_undo_redo%22%5D";
            }

            return this.route('chart', { symbol: symbol, route: route, theme: this.activeTheme});
        },
        markets: function () {
            return this.$store.getters.getMarkets;
        },
        spotOpenOrdersCount: function () {
            if (this.futures) return 0;
            // Get all orders for all pairs
            const orders = this.$store.getters.getOpenOrders(null);
            return orders && orders.length ? orders.length : 0;
        },
        futuresPositionsCount: function () {
            if (!this.futures) return 0;
            // Get all positions for all pairs
            const positions = this.$store.getters.getFuturesOpenOrders(null);
            return positions && positions.length ? positions.length : 0;
        },
        futuresLimitOrdersCount: function () {
            if (!this.futures) return 0;
            // Get all limit orders for all pairs
            const orders = this.$store.getters.getFuturesOpenLimitOrders(null);
            return orders && orders.length ? orders.length : 0;
        },
    },
    mounted() {

        if(this.futures && !this.market.data.has_futures) {
            return this.$inertia.visit(this.route('markets'));
        }

        this.loadFavorites();

        if(_.isEmpty(this.markets)) {
            this.$store.dispatch('fetchMarkets', this.route('markets.api.ticker'));
        }

        this.$worker.$on('themeChanged', (data) => {
           this.chartIteration++;
            this.activeTheme = data;
        });

        this.chartScreen = this.chart == "chart";

        window.globalMarket = this.market.data;

        this.marketFavorited = this.isFavorite(this.market.data.name);

        this.onResize();
        window.addEventListener('resize', this.onResize, { passive: true })

    },
    methods: {
        toggleChart() {
            this.chartScreen = !this.chartScreen;
        },
        setFirstTab(type) {
            this.mobileFirstTab = type;
        },
        setOrderType(type) {
            this.orderType = type;
            //this.buyErrorField = null;
            //this.sellErrorField = null;
        },
        onResize () {
            if(window.innerWidth >= 986) {
                if(!this.futures) {
                    this.$inertia.visit(this.route('market', window.globalMarket.name));
                } else {
                    this.$inertia.visit(this.route('futures-market', window.globalMarket.name));
                }
            } else {
                //this.$inertia.visit(this.route('market.lite', window.globalMarket.name));
            }
        },
        toggleIframe() {
            this.chartLoaded = true;
        },
        startFavoriteToggle(market) {
            this.favoriteToggle(market)
            this.marketFavorited = !this.marketFavorited;
        }
    }
})
</script>
