<script>
import Template from '{Template}/Web/Pages/Staking/Staking.template'
import AppLayout from '@/Layouts/AppLayout'
import IconFilter from "@/Components/Table/IconFilter";
import {math_percentage} from "@/Functions/Math";

export default Template({
    components: {
        AppLayout,
        IconFilter,
    },
    data() {
        return {
            redemptionDate: '',
            valueDate: '',
            state: false,
            sending: false,
            form: {
                id: null,
                amount: '',
            },
            activeReward: '',
            activeDays: '',
            calculatedReward: '',
        }
    },
    props: {
        staking: Object,
        balance: String
    },
    mounted() {

    },
    methods: {
        submit() {

            if(!this.$page.props.user) {
                return this.$inertia.visit(this.route('login'));
            }

            if(!this.activeReward) {
                return this.$toast.error('Please select the staking period.');
            }

            if(this.sending) return;

            if (confirm(this.$t("Are you sure you want to stake your coins and carefully checked staking conditions? Please confirm your action")) == true) {

                this.sending = true;

                this.form.id = this.staking.id;
                this.form.days = this.activeDays;

                axios.post(this.route('staking.submit'), this.form).then((response) => {
                    this.sending = false;
                    this.$toast.success('Your coins successfully have been staked');
                    this.$inertia.visit(this.route('stakings', {'sort': 'my'}));
                }).catch(error => {
                    this.sending = false;
                    _.each(error.response.data.errors, (field, key) => {
                        if (field[0] !== "") {
                            this.$toast.error(field[0]);
                        }
                    });
                });
            }
        },
        login() {
            this.$inertia.visit(this.route('login'));
        },
        setRange(days, reward) {
            this.activeReward = reward;
            this.activeDays = days;
            this.calculate();
            this.calculateRedemption();
        },
        calculate() {

            if(!this.activeDays || !this.form.amount) return;
            this.calculatedReward = parseFloat(math_percentage(this.form.amount, this.activeReward)).toFixed(8);
        },
        calculateRedemption() {
            axios.get(this.route('staking.redemption.calculate'), {
                params: {
                    days: this.activeDays
                }
            }).then((response) => {
                if(response.data.value_date) {
                    this.redemptionDate = response.data.redemption_date;
                    this.valueDate = response.data.value_date;
                }
            }).catch(error => {

            });
        },
        handleInput ($event) {

            let keyCode = ($event.keyCode ? $event.keyCode : $event.which);

            if ((keyCode < 48 || keyCode > 57) && (keyCode !== 46 || this.form.amount.toString().indexOf('.') != -1)) {
                $event.preventDefault();
            }

            let precision = 8;

            // restrict to 2 decimal places
            if(this.form.amount != null && this.form.amount.toString().indexOf(".")>-1 && (this.form.amount.toString().split('.')[1].length >= precision)){
                $event.preventDefault();
            }
        },
        clearInput ($event) {
            let field = this.form.amount.toString();

            if(field.charAt(0) == '.') {
                this.form.amount = 0;
                return;
            }

            if (/^0+\.\d+/.test( field )) {
                this.form.amount = field.replace(/^0+/, '0');
            }

            if (/^0+\d+/.test( field )) {
                this.form.amount = field.replace(/^0+/, '');
            }
        },
    },
    watch: {
        'form.amount': function (type, newType) {
            this.calculate();
        },
    }
})
</script>
