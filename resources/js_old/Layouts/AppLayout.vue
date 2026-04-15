<script>
    import Template from '{Template}/Web/Layout/App.template'
    import Socket from "@/Jetstream/Socket";
    import ThemeMode from "@/Components/ThemeMode";
    import LanguageSwitcher from "@/Components/LanguageSwitcher";
    import BottomMenu from "@/Components/BottomMenu";
    import SidebarMenu from "@/Components/SidebarMenu";
    import OnRampSwap from "@/Components/OnRampSwap";

    export default Template({
        components: {
            Socket,
            ThemeMode,
            LanguageSwitcher,
            BottomMenu,
            SidebarMenu,
            OnRampSwap
        },

        computed: {
            logo() {
                return this.$page.props.siteLogo
            },
            isHomePage() {
                return this.$page.props.isHome;
            },
            isMarketPage() {
                return this.$page.props.isMarket;
            },
            time() {
                return this.currentTime;
            },
            currentYear() {
                return new Date().getFullYear();
            }
        },
        beforeDestroy: function(){

            window.removeEventListener('resize', this.mq)

            clearInterval( this.timeInterval )
        },
        created() {

            window.addEventListener('resize', this.mq)

            this.currentTime = this.serverTime();

            this.timeInterval = setInterval(() => {
                this.currentTime = this.serverTime();
            }, 1000);
        },
        data() {
            return {
                profileVisible: false,
                timeInterval: null,
                currentTime: null,
                showingUserProfileDropdown: false,
                showingLanguageDropdown: false,
                showingNavigationDropdown: false,
                showingSettingsDropdown: false,
                menuToggled: false,
                isMobile: false
            }
        },
        mounted() {
          this.mq();
          this.setUser();
        },
        methods: {
            mq () {
                if (typeof window.matchMedia !== "undefined") {
                    this.isMobile = window.matchMedia('(max-width: 1000px)').matches;
                }
            },
            setUser() {
                if(this.$page && this.$page.props.user && !this.$store.getters.getUser) {
                    this.$store.dispatch('setUser', {user: this.$page.props.user});
                }
            },
            isUrl(urls) {
                let currentUrl = this.$page.url.substr(1).split('/');
                if(currentUrl[0]) {
                    return currentUrl[0].startsWith(urls)
                }
            },
            setProfile() {
                this.$inertia.visit(this.route('login'));
            },
            showBuyCryptoModal() {
                this.$worker.$emit("openBuyCryptoModal");
            },
            serverTime() {

                let timezone = this.$page.props.timezone;

                return new Intl.DateTimeFormat('en-US', {
                    timeZone: timezone,
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false,
                    timeZoneName: 'short'
                }).format(new Date());
            }
        },
    })
</script>
