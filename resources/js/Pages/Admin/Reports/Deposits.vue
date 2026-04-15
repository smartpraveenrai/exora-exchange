<script>
import Template from '{Template}/Admin/Pages/Admin/Reports/Deposits.template'
import AppLayout from '@/Layouts/AdminLayout'
import Welcome from '@/Jetstream/Welcome'
import NavButton from "@/Jetstream/NavButton";
import Pagination from '@/Jetstream/Pagination'
import NavLink from "@/Jetstream/NavLink";
import Badge from "@/Jetstream/Badge";
import SearchFilter from '@/Jetstream/SearchFilter'
import pickBy from 'lodash/pickBy'
import throttle from 'lodash/throttle'
import mapValues from 'lodash/mapValues'
import {string_cut} from "@/Functions/String";
import AdminReportsTab from "@/Components/Reports/AdminReportsTab";
import TextInput from '@/Jetstream/TextInput'

export default Template({
    components: {
        Badge,
        NavLink,
        TextInput,
        AppLayout,
        Welcome,
        Pagination,
        SearchFilter,
        AdminReportsTab,
        NavButton
    },
    props: {
        deposits: Object,
        filters: Object,
        currencies: Object,
    },
    data() {
        return {
            loading: false,
            missingOpened: false,
            sending: false,
            form: {
                search: this.filters.search,
                type: this.filters.type,
            },
            depositForm: {
                address: null,
            }
        }
    },
    methods: {
        format_string(string, limit) {
            return string_cut(string, limit);
        },
        doCopy(string) {
            this.$copyText(string).then(() => {
                this.$toast.open('Text was copied to the clipboard');
            }, function (e) {

            })
        },
        reset() {
            this.form = mapValues(this.form, () => null)
        },
        getList() {
            let query = pickBy(this.form)
            this.$inertia.replace(this.route('admin.reports.deposits', Object.keys(query).length ? query : { remember: 'forget' }))
        },
        transfer(deposit, key) {

            this.deposits.data[key].wallet_transfer_status = 'pending';
            this.deposits.data[key].wallet_transfer_ago = 1;

            axios.post(this.route('admin.reports.deposits.resync'), {
                id: deposit.id,
            }).then(() => {

            });
        },
        dateDifference(created) {

        },
        openMissing() {
            this.missingOpened = !this.missingOpened;
        },
        searchTx() {

            if(this.loading) return false;

            if(!this.depositForm.address) {
                alert('Please enter wallet address');
                return;
            }

            this.loading = true;

            axios.post(this.route('admin.reports.deposits.recheck'), this.depositForm).then((res) => {
                this.loading = false;
                this.getList();

                if(res.data.success) {
                    this.$toast.open('The task was processed');
                } else {
                    this.$toast.error('Wallet address not found');
                }

            }).catch(error => {
                this.loading = false;
                this.$toast.error('Internal error');
            });
        }
    },
    watch: {
        form: {
            handler: throttle(function() {
                this.getList()
            }, 150),
            deep: true,
        },
    },
})
</script>
