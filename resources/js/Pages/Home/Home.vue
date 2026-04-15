<script>
import Template from '{Template}/Web/Pages/Home/Home.template'
import AppLayout from '@/Layouts/AppLayout'
import MarketMixin from "@/Mixins/Market/MarketMixin";
import TableFilter from "@/Mixins/Filter/TableFilter";
import MarketChannel from "@/Store/Channels/Public/Market/MarketChannel";
import MarqueeSlider from '@/Components/MarqueeSlider'
import { Hooper, Slide } from 'hooper';
import 'hooper/dist/hooper.css';

export default Template({
    components: {
        AppLayout,
        MarketChannel,
        MarqueeSlider,
        Hooper,
        Slide
    },
    data() {
        return {
            numAbbr: '',
            activeMarketTab: 'hot',
            hooperSettings: {
                itemsToShow: 4,
                vertical: false,
                autoPlay: true,
                touchDrag: true,
                mouseDrag: true,
                wheelControl: false,
                playSpeed: 3000,
                infiniteScroll: true,
                breakpoints: {
                    270: {
                        itemsToShow: 1,
                    },
                    576: {
                        itemsToShow: 2,
                    },
                    992: {
                        itemsToShow: 4,
                    },
                }
            }
        }
    },
    props: {
        articles: Object,
        stakings: Object,
        launchpads: Object,
    },
    methods: {
        setMarketTab(tab) {
            this.activeMarketTab = tab;
            if (tab === 'hot') {
                this.setFilter('qVolume', 'desc', true);
            } else if (tab === 'gainers') {
                this.setFilter('change', 'desc', true);
            } else if (tab === 'losers') {
                this.setFilter('change', 'asc', true);
            } else if (tab === 'new') {
                this.setFilter('listed_at', 'desc', true);
            }
        },
        setStaking(staking) {
            this.$inertia.visit(this.route('staking', staking.id));
        },
        setLaunchpad(launchpad) {
            this.$inertia.visit(this.route('launchpad', launchpad.id));
        },
        setArticle(article) {
            this.$inertia.visit(this.route('article', article.id));
        },
        formatNumber(volume, digits) {
            return numAbbr(volume, 2);
        }
    },
    computed: {
        sliderMarkets: function () {
            let markets = this.$store.getters.getMarkets;
            if (markets && markets.length) {
                return _.orderBy(markets, (market) => {
                    return parseFloat(market['qVolume']);
                }, 'desc');
            }
            return [];
        },
        topMarkets: function () {
            let markets = this.$store.getters.getMarkets;
            if (markets && markets.length) {
                return _.take(_.orderBy(markets, (market) => {
                    if (this.filter.filterBy == 'name') {
                        return market[this.filter.filterBy];
                    } else {
                        return parseFloat(market[this.filter.filterBy]);
                    }
                }, this.filter.filterDirection == 'desc' ? 'desc' : 'asc'), 8);
            }
            return [];
        },
    },
    mixins: [MarketMixin, TableFilter],
    mounted() {

        if (_.isEmpty(this.markets)) {
            this.$store.dispatch('fetchMarkets', this.route('markets.api.ticker'));
        }

        this.$worker.$on('updateMarketWorker', (market) => {
            this.marketChangeWatcher(market);
        });

        this.setFilter('qVolume', 'desc', true);

        // Initialize Typer effect
        if (!this.$page.props.alt && window.TyperSetup) {
            window.TyperSetup();
        }
    }
});
</script>
