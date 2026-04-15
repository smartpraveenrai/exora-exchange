<script>
    import ApiTokenManager from './ApiTokenManager'
    import AppLayout from '@/Layouts/AppLayout'
    import Template from '{Template}/Web/Pages/API/Index.template'

    export default Template({
        props: [
            'tokens',
            'availablePermissions',
            'defaultPermissions',
        ],
        components: {
            ApiTokenManager,
            AppLayout,
        },
        methods: {
            setPage(page, external = false) {

                if(external) {
                    return this.$inertia.visit(this.route(page, {'lite': 1}));
                }

                this.$inertia.visit(this.route('profile.show', {'slug': page, 'lite': 1}));
            },
        }
    });
</script>
