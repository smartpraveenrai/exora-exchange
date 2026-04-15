<script>
import Template from '{Template}/Admin/Pages/Admin/Users/Form.template'
import AppLayout from '@/Layouts/AdminLayout'
import NavButtonLink from "@/Jetstream/NavButtonLink";
import TextInput from '@/Jetstream/TextInput'
import TextareaInput from "@/Jetstream/TextareaInput";
import LoadingButton from "@/Jetstream/LoadingButton";
import TrashedMessage from "@/Jetstream/TrashedMessage";
import SelectInput from "@/Jetstream/SelectInput";
import EmptyColumn from "@/Jetstream/EmptyColumn";

const defaultForm = {
    name: null,
    deactivated: null,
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
        EmptyColumn
    },
    props: {
        isEdit: {
            type: Boolean,
            default: false,
        },
        errors: Object,
        model: Object,
        roles: Object,
        has2fa: {
            type: Boolean,
            default: false,
        },
    },
    remember: 'form',
    data() {
        return {
            userRoles: {},
            sending: false,
            disabling2fa: false,
            twoFactorEnabled: this.has2fa,
            form: Object.assign({}, defaultForm),
        }
    },
    mounted() {
        if(this.isEdit) {
            this.form = this.model;
            this.userRoles = {
                user_editor: this.roles.includes('user_editor'),
                content_editor: this.roles.includes('content_editor'),
                assets_editor: this.roles.includes('assets_editor'),
                finance_manager: this.roles.includes('finance_manager'),
                p2p_appeal_judge: this.roles.includes('p2p_appeal_judge'),
                superadmin: this.roles.includes('superadmin'),
                admin: this.roles.includes('admin'),
            }
        }
    },
    computed: {
        subTitle: function () {
            return this.model.name;
        },
        actionButtonTitle: function () {
            return 'Update User';
        },
    },
    methods: {
        destroy() {

            if(this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we enabled READ ONLY mode to protect our demo content.')
            }

            if (confirm('Are you sure you want to delete this user?')) {
                this.$inertia.delete(this.route('admin.users.destroy', this.model.id), {
                    onSuccess: () => { this.$toast.open('User was deleted'); }
                })
            }
        },
        submit() {

            if(this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we enabled READ ONLY mode to protect our demo content.')
            }

            let afterRequest = {
                onStart: () => this.sending = true,
                onFinish: () => this.sending = false,
                onSuccess: () => {
                    this.$toast.open('User was updated');
                },
                onError: () => {
                    this.$toast.error('There are some form errors');
                }
            };

            this.$inertia.put(this.route('admin.users.update', this.model.id), this.form, afterRequest);
        },
        submitRoles() {

            if(this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we enabled READ ONLY mode to protect our demo content.')
            }

            let afterRequest = {
                onStart: () => this.sendingRoles = true,
                onFinish: () => this.sendingRoles = false,
                onSuccess: () => {
                    this.$toast.open('User Roles were updated');
                },
                onError: () => {
                    this.$toast.error('There are some form errors');
                }
            };

            this.$inertia.put(this.route('admin.users.roles.update', this.model.id), {roles: this.userRoles}, afterRequest);
        },
        disable2fa() {
            if (this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we enabled READ ONLY mode to protect our demo content.');
            }

            if (!confirm('Are you sure you want to disable Two-Factor Authentication for this user? They will need to set it up again.')) {
                return;
            }

            this.disabling2fa = true;

            axios.post(this.route('admin.users.disable2fa', this.model.id))
                .then(response => {
                    this.disabling2fa = false;
                    if (response.data.success) {
                        this.twoFactorEnabled = false;
                        this.$toast.open(response.data.message);
                    } else {
                        this.$toast.error(response.data.message);
                    }
                })
                .catch(error => {
                    this.disabling2fa = false;
                    this.$toast.error(error.response?.data?.message || 'Failed to disable 2FA');
                });
        },
    },
});
</script>
