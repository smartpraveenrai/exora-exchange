<script>
import Template from '{Template}/Web/Pages/Market/Partials/Trades.template'
import {math_formatter} from "@/Functions/Math";

export default Template({
    props: {
        market: Object,
    },
    data() {
        return {
            orders: null,
            ordersInterval: null,
            limit: 20,
        }
    },
    mounted() {
        if(this.$page.props.user) {
            this.fetchOrders();

            this.ordersInterval = setInterval(() => {
                this.fetchOrders();
            }, 5000)
        }
    },
    beforeDestroy: function(){
        clearInterval(this.ordersInterval)
    },
    methods: {
        fetchOrders() {
            axios.get(this.route('orders.api.trades')).then(response => {
                this.orders = response.data.data;
            });
        },
        decimal_format(value, decimal, type = '') {

            let formatted = math_formatter(value, decimal);

            if(type == "fiat") {
                formatted = numeral(formatted).format('0,0.00');
            }

            return formatted;
        },
    }
})
</script>
