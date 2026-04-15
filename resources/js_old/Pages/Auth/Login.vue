<script>
    import Template from '{Template}/Web/Pages/Auth/Login.template';
    import JetAuthenticationCard from '@/Jetstream/AuthenticationCard'
    import JetAuthenticationCardLogo from '@/Jetstream/AuthenticationCardLogo'
    import JetButton from '@/Jetstream/Button'
    import JetInput from '@/Jetstream/Input'
    import JetCheckbox from '@/Jetstream/Checkbox'
    import JetLabel from '@/Jetstream/Label'
    import JetValidationErrors from '@/Jetstream/ValidationErrors'
    import AppBasicLayout from '@/Layouts/AppBasicLayout'
    import VueRecaptcha from 'vue-recaptcha';
    import JetDialogModal from '@/Jetstream/DialogModal'
    import JetSecondaryButton from '@/Jetstream/SecondaryButton'
    import QrCode from 'vue-qrcode-component'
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
            JetDialogModal,
            JetSecondaryButton,
            QrCode,
            WalletConnect,
            PhoneInput
        },

        props: {
            errors: Object,
            canResetPassword: Boolean,
            status: String
        },

        data() {
            return {
                activeTab: 'email', // 'email', 'phone', 'qr'
                form: this.$inertia.form({
                    email: '',
                    phone: '',
                    password: '',
                    remember: false,
                    'g-recaptcha-response': false,
                }),
                qrToken: null,
                qrKey: 0,
                qrApproved: false,
                qrCodeEnabled: false,
            }
        },
        mounted() {
            // Only fetch QR token if QR tab is active
            if (this.activeTab === 'qr') {
                this.fetchQrCodeToken(true);
            }

            this.fetchInterval = setInterval(() => {
                if (this.activeTab === 'qr') {
                    this.fetchQrCodeToken();
                }
            }, 5000);
        },
        watch: {
            activeTab(newTab) {
                if (newTab === 'qr') {
                    this.showQrCode();
                } else {
                    this.closeQrCode();
                }
            }
        },
        beforeDestroy: function(){
            clearInterval(this.fetchInterval);
        },
        methods: {
            submit() {
                const submitData = {
                    ...this.form.data(),
                    remember: this.form.remember ? 'on' : ''
                };
                
                // Clear fields based on active tab
                if (this.activeTab === 'phone') {
                    submitData.email = '';
                } else if (this.activeTab === 'email') {
                    submitData.phone = '';
                } else {
                    // QR code - don't submit form
                    return;
                }
                
                this.form
                    .transform(() => submitData)
                    .post(this.route('login'), {
                        onFinish: () => {
                            this.form.reset('password')
                            if (this.$refs.recaptcha) {
                                this.$refs.recaptcha.reset()
                            }
                        },
                    })
            },
            setActiveTab(tab) {
                this.activeTab = tab;
                if (tab === 'qr') {
                    this.showQrCode();
                } else {
                    this.closeQrCode();
                }
            },
            onVerify: function (response) {
                Object.defineProperty(this.form, 'g-recaptcha-response', {
                    value: response
                });
            },
            showReadonlyPopup() {
                this.$toast.error('New User Registration is disabled in DEMO mode, please use predefined user credentials instead.')
            },
            showQrCode() {
                this.qrCodeEnabled = true;
                this.fetchQrCodeToken(true);
            },
            closeQrCode() {
                this.qrCodeEnabled = false;
            },
            fetchQrCodeToken(force = false) {

                if(!this.qrCodeEnabled && !force) return;

                axios.get(this.route('auth.qr-code-token'), {
                    params: {
                        prevtoken: this.qrToken
                    }
                }).then((response) => {

                    if(this.qrToken !== response.data.token) {
                        this.qrKey++;
                    }

                    this.qrToken = response.data.token;

                    if(response.data.isLogged) {
                        this.qrApproved = true;
                        window.location.reload();
                    }

                }).catch(error => {

                });
            }

        }
    });
</script>
