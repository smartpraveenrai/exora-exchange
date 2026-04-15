<script>
import Template from '{Template}/Web/Pages/Fees.template'
import AppLayout from '@/Layouts/AppLayout'

export default Template({
  components: { AppLayout },
  props: {
    currencies: Array,
  },
  methods: {
    fmt(v, d = 8) {
      if (v === null || v === undefined || v === '') return '0'
      const num = Number(v)
      if (isNaN(num)) return v
      return num.toFixed(d)
    },
    networkKeyBySlug(slug) {
      // map network slug to currency fee suffix keys
      const map = {
        erc20: 'erc',
        bep20: 'bep',
        trc20: 'trc',
        matic20: 'matic',
        solspl: 'sol',
        matic: 'matic',
        sol: 'sol',
      }
      return map[slug] || null
    },
    // Build per-network Deposit Fee display string using percent + fixed parts
    depositFeeFor(c, netSlug) {
      const key = this.networkKeyBySlug(netSlug)
      const percent = (c.deposit_fee !== undefined && c.deposit_fee !== null && c.deposit_fee !== '') ? `${Number(c.deposit_fee).toFixed(4)}%` : ''
      let fixed = ''
      if (key && c[`deposit_fee_${key}_fixed`] !== undefined && c[`deposit_fee_${key}_fixed`] !== null) {
        fixed = this.fmt(c[`deposit_fee_${key}_fixed`])
      } else if (c.deposit_fee_fixed !== undefined && c.deposit_fee_fixed !== null) {
        fixed = this.fmt(c.deposit_fee_fixed)
      }
      if (percent && fixed && Number(fixed) !== 0) return `${fixed}`
      if (percent) return percent
      return fixed || '0'
    },
    // Build per-network Withdrawal Fee: variable + fixed
    withdrawFeeFor(c, netSlug) {
      const key = this.networkKeyBySlug(netSlug)
      let variable = ''
      if (key && c[`withdraw_fee_${key}`] !== undefined && c[`withdraw_fee_${key}`] !== null) {
        variable = this.fmt(c[`withdraw_fee_${key}`])
      } else if (c.withdraw_fee !== undefined && c.withdraw_fee !== null) {
        variable = this.fmt(c.withdraw_fee)
      }
      let fixed = ''
      if (key && c[`withdraw_fee_${key}_fixed`] !== undefined && c[`withdraw_fee_${key}_fixed`] !== null) {
        fixed = this.fmt(c[`withdraw_fee_${key}_fixed`])
      } else if (c.withdraw_fee_fixed !== undefined && c.withdraw_fee_fixed !== null) {
        fixed = this.fmt(c.withdraw_fee_fixed)
      }
      if (variable && Number(variable) !== 0 && fixed && Number(fixed) !== 0) return `${fixed}`
      if (variable && Number(variable) !== 0) return variable
      return fixed || '0'
    },
    networkName(n) {
      // Prefer readable name if exists, else slug uppercased
      if (!n) return ''
      if (n.name) return n.name
      if (n.slug) return n.slug.toUpperCase()
      return `#${n.id}`
    }
  }
})
</script>
