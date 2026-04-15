<script>
import Template from '{Template}/Web/Pages/TradingRules.template'
import AppLayout from '@/Layouts/AppLayout'

export default Template({
  components: { AppLayout },
  props: {
    markets: Array,
    makerFee: Number,
    takerFee: Number,
  },
})
</script>
