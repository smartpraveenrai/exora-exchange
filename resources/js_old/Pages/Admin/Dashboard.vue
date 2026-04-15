<script>
    import Template from '{Template}/Admin/Pages/Admin/Dashboard.template'
    import AppLayout from '@/Layouts/AdminLayout'
    import NavButton from "@/Jetstream/NavButton";
    import TextInput from '@/Jetstream/TextInput'
    import TextareaInput from "@/Jetstream/TextareaInput";
    import LoadingButton from "@/Jetstream/LoadingButton";
    import TrashedMessage from "@/Jetstream/TrashedMessage";
    import SelectInput from "@/Jetstream/SelectInput";
    import EmptyColumn from "@/Jetstream/EmptyColumn";
    import Badge from "@/Jetstream/Badge";

    export default Template({
        components: {
            NavButton,
            AppLayout,
            TextInput,
            TextareaInput,
            LoadingButton,
            TrashedMessage,
            SelectInput,
            EmptyColumn,
            Badge
        },
        props: {
            stats: Object,
            services: Array,
            last: String,
            version: String,
            readonlyMode: Boolean,
        },
        data() {
            return {
                interval: null,
                loading: false,
                socketState: false,
                testProgress: {
                    is_running: false,
                    current_service: null,
                    progress: 0,
                    services_checked: 0,
                    services_total: 0,
                },
                progressInterval: null,
            }
        },
        computed: {
            socketConnection() {
                return window.Echo && window.Echo.connector.pusher.connection.state == "connected";
            },
        },
        mounted() {
            setTimeout(() => {
                this.testWebsockets();
            }, 3000);
        },
        beforeDestroy: function(){
            clearInterval(this.interval);
            this.stopProgressPolling();
        },
        methods: {
            getList() {
                this.$inertia.replace(this.route('admin.dashboard'), {preserveScroll: true});
            },
            testServices() {
                if(this.loading) return;

                this.loading = true;
                this.testProgress = {
                    is_running: true,
                    current_service: 'Initializing...',
                    progress: 0,
                    services_checked: 0,
                    services_total: 36,
                };

                clearInterval(this.interval);
                clearInterval(this.progressInterval);

                this.$toast.open('Running system health check...');

                // Start polling for progress
                this.startProgressPolling();

                axios.get(this.route('admin.system.monitor.test')).then(response => {
                    // Wait for progress to complete
                }).catch(error => {
                    this.loading = false;
                    this.stopProgressPolling();
                    this.$toast.error('Failed to run health check');
                });
            },
            startProgressPolling() {
                this.progressInterval = setInterval(() => {
                    this.fetchProgress();
                }, 500);
            },
            stopProgressPolling() {
                if (this.progressInterval) {
                    clearInterval(this.progressInterval);
                    this.progressInterval = null;
                }
            },
            fetchProgress() {
                axios.get(this.route('admin.system.monitor.progress')).then(response => {
                    this.testProgress = response.data;
                    
                    if (!response.data.is_running && this.loading) {
                        this.loading = false;
                        this.stopProgressPolling();
                        this.$toast.open('Health check completed!');
                        this.getList();
                    }
                }).catch(error => {
                    // Silent fail
                });
            },
            testWebsockets() {
                this.services.forEach((service, index) => {
                    if(service.title == "Websockets") {
                        this.services[index].status = this.socketState || this.socketConnection ? "online" : "offline";
                    }
                });
                this.storeWebsockets();
            },
            storeWebsockets() {
                axios.post(this.route('admin.system.monitor.websocket'), {
                    status: this.socketConnection,
                }).then(() => {

                });
            }
        },
    })
</script>
