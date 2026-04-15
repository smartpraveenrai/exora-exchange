<script>
import Template from '{Template}/Admin/Pages/Admin/ColdStorage/Form.template'
import AppLayout from '@/Layouts/AdminLayout'
import NavButtonLink from "@/Jetstream/NavButtonLink";
import TextInput from '@/Jetstream/TextInput'
import TextareaInput from "@/Jetstream/TextareaInput";
import LoadingButton from "@/Jetstream/LoadingButton";
import TrashedMessage from "@/Jetstream/TrashedMessage";
import SelectInput from "@/Jetstream/SelectInput";
import EmptyColumn from "@/Jetstream/EmptyColumn";
import JetInputError from '@/Jetstream/InputError';

const defaultForm = {
    'cold_min_balance_amount': null,
    'cold_transfer_amount': null,
    'network_id': null,
    'currency_id': null,
    'status': true,
};

export default Template({
    components: {
        NavButtonLink,
        AppLayout,
        TextInput,
        TextareaInput,
        LoadingButton,
        TrashedMessage,
        SelectInput,
        EmptyColumn,
        JetInputError
    },
    props: {
        isEdit: {
            type: Boolean,
            default: false,
        },
        errors: Object,
        coldStorage: Object,
        currencies: Array,
        networks: Array,
    },
    remember: 'form',
    data() {
        return {
            sending: false,
            form: Object.assign({}, defaultForm),
        }
    },
    mounted() {
        if(this.isEdit) {
            this.form = this.coldStorage;
        }
    },
    computed: {
        subTitle: function () {
            return this.isEdit ? 'Edit' : 'Create';
        },
        actionButtonTitle: function () {
            return this.isEdit ? 'Update Cold Storage' : 'Create Cold Storage';
        },
    },
    methods: {
        submit() {

            if(this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we enabled READ ONLY mode to protect our demo content.')
            }

            let afterRequest = {
                onStart: () => this.sending = true,
                onFinish: () => this.sending = false,
                onSuccess: () => {
                    this.$toast.open('Database updated');
                },
                onError: () => {
                    this.$toast.error('There are some form errors');
                }
            };

            if(this.isEdit) {
                this.$inertia.put(this.route('admin.cold_storage.update', this.coldStorage.id), this.form, afterRequest);
            } else {
                this.$inertia.post(this.route('admin.cold_storage.store'), this.form, afterRequest);
            }
        },
        destroy() {

            if(this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we enabled READ ONLY mode to protect our demo content.')
            }

            if (confirm('Are you sure you want to delete this cold storage?')) {
                this.$inertia.delete(this.route('admin.cold_storage.destroy', this.coldStorage().id), {
                    onSuccess: () => { this.$toast.open('Cold Storage was deleted'); }
                })
            }
        },
    },
});
</script>
