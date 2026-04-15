<script>
import Template from '{Template}/Web/Pages/Market/Markets.template'
import AppLayout from '@/Layouts/AppLayout'
import TableFilter from "@/Mixins/Filter/TableFilter";
import IconFilter from "@/Components/Table/IconFilter";
import MarketMixin from "@/Mixins/Market/MarketMixin";
import MarketChannel from "@/Store/Channels/Public/Market/MarketChannel";
import MarketsTrends from "@/Pages/Market/Partials/MarketsTrends";

export default Template({
    components: {
        AppLayout,
        IconFilter,
        MarketChannel,
        MarketsTrends
    },
    mixins: [MarketMixin, TableFilter],
    props: {
        initialSort: { type: String, default: null }, // 'spot' | 'futures' | 'options'
    },
    data() {
        return {

        }
    },
    computed: {
        markets: function () {

            let markets = _.map(this.$store.getters.getMarkets, (market) => {
                market['favorite'] = this.isFavorite(market.name);
                return market;
            });

            let orderMarkets = _.orderBy(markets, (market) => {

                if(this.filter.filterBy == 'name') {
                    return market[this.filter.filterBy];
                } else {
                    return parseFloat(market[this.filter.filterBy]);
                }

            }, this.filter.filterDirection == 'desc' ? 'desc' : 'asc');

            return _.filter(orderMarkets, (market) => {
                let sortedBy = true;

                if(this.filter.type == "favorites") {
                    sortedBy = market.favorite == true;
                } else if (this.filter.type == "meme") {
                    sortedBy = market.is_meme == true;
                } else if (this.filter.type == "is_layer_one") {
                    sortedBy = market.is_layer_one == true;
                } else if (this.filter.type == "is_layer_two") {
                    sortedBy = market.is_layer_two == true;
                } else if (this.filter.type == "is_innovation") {
                    sortedBy = market.is_innovation == true;
                } else if (this.filter.type == "is_ai") {
                    sortedBy = market.is_ai == true;
                } else if (this.filter.type == "is_defi") {
                    sortedBy = market.is_defi == true;
                } else if (this.filter.type == "is_gamefi") {
                    sortedBy = market.is_gamefi == true;
                } else if (this.filter.type == "is_pow") {
                    sortedBy = market.is_pow == true;
                } else if (this.filter.type == "is_fan_tokens") {
                    sortedBy = market.is_fan_tokens == true;
                } else if (this.filter.type == "is_nft") {
                    sortedBy = market.is_nft == true;
                } else if(this.filter.sortBy == "futures") {
                    sortedBy = market.has_futures == true;
                } else if(this.filter.sortBy == "options") {
                    sortedBy = market.has_options == true;
                } else if(this.filter.sortBy) {
                    sortedBy = market.quote_currency == this.filter.sortBy;
                }

                return market.name.toLowerCase().includes(this.filter.search.toLowerCase()) && sortedBy;
            });
        },
    },
    beforeDestroy () {
        if (typeof window !== 'undefined') {
            window.removeEventListener('resize', this.onResize, { passive: true })
        }
    },
    mounted() {

        this.loadFavorites();

        // Set initial tab if provided
        if (this.initialSort === 'futures') this.setSort('futures');
        else if (this.initialSort === 'options') this.setSort('options');
        else if (this.initialSort === 'spot') this.setSort(null);

        this.setFilter('qVolume', 'desc', true);

        if(_.isEmpty(this.markets)) {
            this.$store.dispatch('fetchMarkets', this.route('markets.api.ticker'));
        }

        this.onResize();
        window.addEventListener('resize', this.onResize, { passive: true })

        this.$worker.$on('updateMarketWorker', (market) => {
            this.marketChangeWatcher(market);
        });

    },
    methods: {
        filterName(name) {

            if(this.filter.sortBy == "futures") {
                name = name.replace('-', '').replace('_', '').replace(':', '')
            }

            return name;
        },
        onResize () {

        },
        formatNumber(volume, digits) {
            return numAbbr(volume, digits);
        },

    },
    watch: {
        valueInStore(newValue, oldValue) {
            this.myValue.prev = oldValue
            this.myValue.latest = newValue
        }
    }
})
</script>
