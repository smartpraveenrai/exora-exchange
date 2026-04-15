<script>
import Template from '{Template}/Admin/Pages/Admin/Support/Tickets.template'
import AppLayout from '@/Layouts/AdminLayout'
import Pagination from '@/Jetstream/Pagination'
import Badge from '@/Jetstream/Badge'
import JetDialogModal from '@/Jetstream/DialogModal'
import JetSecondaryButton from '@/Jetstream/SecondaryButton'
import JetDangerButton from '@/Jetstream/DangerButton'

export default Template({
    components: {
        AppLayout,
        Pagination,
        Badge,
        JetDialogModal,
        JetSecondaryButton,
        JetDangerButton,
    },
    props: {
        tickets: Object,
    },
    data() {
        return {
            showReplyModal: false,
            selectedTicket: null,
            replyText: '',
            sending: false,
        }
    },
    methods: {
        openReply(ticket) {
            this.selectedTicket = ticket
            this.replyText = ticket.reply || ''
            this.showReplyModal = true
        },
        closeReply() {
            this.showReplyModal = false
            this.selectedTicket = null
            this.replyText = ''
        },
        sendReply() {
            if (!this.selectedTicket) return
            if (this.$page.props.mode == 'readonly') {
                return this.$toast.warning('In Demo Version we enabled READ ONLY mode to protect our demo content.')
            }

            let afterRequest = {
                onStart: () => this.sending = true,
                onFinish: () => this.sending = false,
                onSuccess: () => {
                    this.$toast.open('Reply sent to the user via email')
                    this.closeReply()
                },
                onError: () => this.$toast.error('There are some form errors'),
                preserveScroll: true,
            }

            this.$inertia.post(this.route('admin.support.tickets.reply', this.selectedTicket.id), {
                reply: this.replyText,
            }, afterRequest)
        }
    }
})
</script>
