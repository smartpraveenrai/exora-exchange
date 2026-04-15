<script>
export default {
    methods: {
        loadFavorites() {
            window.marketFavorites = JSON.parse(localStorage.getItem('marketFavorites')) || [];
        },
        favoriteToggle: function(market) {

            let markets = JSON.parse(localStorage.getItem('marketFavorites')) || [];

            if(markets && markets.includes(market.name)) {

                let index = markets.indexOf(market.name);

                if (index > -1) {
                    markets.splice(index, 1);
                }

                localStorage.setItem('marketFavorites', JSON.stringify(markets));
                window.marketFavorites = markets;

                market['favorite'] = true;
                this.$store.dispatch('updateMarket', {
                    market: market
                });

                return;
            }

            markets.push(market.name);

            localStorage.setItem('marketFavorites', JSON.stringify(markets));
            window.marketFavorites = markets;

            market['favorite'] = false;
            this.$store.dispatch('updateMarket', {
                market: market
            });
        },
        getFavorites() {
            return window.marketFavorites;
        },
        isFavorite(market) {

            if(!market || !window.marketFavorites) return false;

            return window.marketFavorites.includes(market);
        },
        setMarket(market, futures = false, options = false, chart = '') {

            if(futures) {
                if(window.innerWidth < 986) {
                    return this.$inertia.visit(this.route('futures-market.lite', market.name));
                } else {
                    return this.$inertia.visit(this.route('futures-market', market.name));
                }
            }

            if(options) {
                return this.$inertia.visit(this.route('options-market', market.name));
            }

            if(window.innerWidth < 986) {
                this.$inertia.visit(this.route('market.lite', {'market' : market.name, 'chart': chart}));
            } else {
                this.$inertia.visit(this.route('market', {'market' : market.name}));
            }

        },
        marketChangeWatcher(market) {

            let className = null;

            if(market.last > market.prevlast) {
                className = 'color-buy';
            } else if(market.last < market.prevlast) {
                className = 'color-sell';
            }

            if(className && this.$refs[market.name]) {

                if(this.$refs[market.name][0]) {
                    this.toogleMarketClasslist(this.$refs[market.name][0], className);
                } else {
                    this.toogleMarketClasslist(this.$refs[market.name], className);
                }
            }
        },
        toogleMarketClasslist(element, classname) {
            if(!element.classList) return;

            element.classList.add(classname);
            setTimeout(() => {
                element.classList.remove(classname);
            }, 500);
        }
    }
};
</script>
