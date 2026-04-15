<script>
    import AppBasicLayout from '@/Layouts/AppBasicLayout'
    import Template from '{Template}/Web/Pages/Auth/Register.template';
    import JetAuthenticationCard from '@/Jetstream/AuthenticationCard'
    import JetAuthenticationCardLogo from '@/Jetstream/AuthenticationCardLogo'
    import JetButton from '@/Jetstream/Button'
    import JetInput from '@/Jetstream/Input'
    import JetCheckbox from "@/Jetstream/Checkbox";
    import JetLabel from '@/Jetstream/Label'
    import JetValidationErrors from '@/Jetstream/ValidationErrors'
    import VueRecaptcha from 'vue-recaptcha';
    import WalletConnect from '@/Components/WalletConnect'
    import PhoneInput from '@/Components/PhoneInput'

    export default Template({
        components: {
            AppBasicLayout,
            JetAuthenticationCard,
            JetAuthenticationCardLogo,
            JetButton,
            JetInput,
            JetCheckbox,
            JetLabel,
            JetValidationErrors,
            VueRecaptcha,
            WalletConnect,
            PhoneInput
        },
        props: {
            errors: Object,
        },
        data() {
            return {
                activeTab: 'email', // 'email' or 'phone'
                referralState: false,
                referralError: false,
                form: this.$inertia.form({
                    name: '',
                    email: '',
                    phone: '',
                    password: '',
                    password_confirmation: '',
                    terms: false,
                    referral: '',
                    'g-recaptcha-response': false,
                })
            }
        },
        mounted() {

            const params = new URLSearchParams(window.location.search);

            if(params.get('ref')) {
                this.referralError = true;
            }

            if(this.$page.props.referral_code) {
                this.referralState = true;
                this.form.referral = this.$page.props.referral_code;
            }

            if(this.$page.props.referral_code_required) {
                this.referralState = true;
            }
        },
        methods: {
            submit() {
                // Clear fields based on active tab
                const submitData = {
                    ...this.form.data()
                };
                
                if (this.activeTab === 'phone') {
                    submitData.email = '';
                } else {
                    submitData.phone = '';
                }
                
                this.form.transform(() => submitData).post(this.route('register'), {
                    onFinish: () => {
                        this.form.reset('password', 'password_confirmation')
                        if (this.$refs.recaptcha) {
                            this.$refs.recaptcha.reset()
                        }
                    },
                })
            },
            onVerify: function (response) {
                Object.defineProperty(this.form, 'g-recaptcha-response', {
                    value: response
                });
            },
        }
    });
</script>
