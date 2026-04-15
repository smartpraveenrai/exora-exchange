<script>
import Template from '{Template}/Web/Pages/Support/SupportForm.template'
import AppLayout from '@/Layouts/AppLayout'
import TextUserInput from "@/Jetstream/TextUserInput";
import TButton from "@/Jetstream/Button";
import LoadingButton from "@/Jetstream/LoadingButton";
import TextareaInput from "@/Jetstream/TextareaInput";
import VueRecaptcha from 'vue-recaptcha';

const defaultForm = {
    title: "",
    body: "",
    file_id: null,
    'g-recaptcha-response': false,
};

export default Template({
    components: {
        TButton,
        LoadingButton,
        TextUserInput,
        TextareaInput,
        AppLayout,
        VueRecaptcha,
    },
    data() {
        return {
            uploaded: false,
            documentPhoto: null,
            sending: false,
            successNotice: "",
            form: Object.assign({}, defaultForm),
            uploadUrl: this.route('user-file-upload-merchant'),
            uploadHeaders: {
                'X-XSRF-TOKEN' : $cookies.get('XSRF-TOKEN')
            }
        }
    },
    computed: {
        actionButtonTitle: function () {
            return 'Submit';
        },
    },
    props: {
        errors: Object,
        success: String,
    },
    mounted() {
        if (this.success) {
            this.successNotice = this.success;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    },
    methods: {
        submit() {
            if(this.sending) return;
            this.sending = true;

            let afterRequest = {
                onStart: () => { this.sending = true; this.successNotice = ""; },
                onFinish: () => { this.sending = false; if (this.$refs.recaptcha) this.$refs.recaptcha.reset(); },
                onSuccess: () => {
                    this.sending = false;
                    this.successNotice = this.$t('Your request has been submitted successfully. Our support team will review it and respond as soon as possible over your email.');
                    this.$toast.open(this.$t('Your message was submitted'));
                    this.form = Object.assign({}, defaultForm);
                    this.documentPhoto = null;
                    this.uploaded = false;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                onError: () => {
                    this.sending = false;
                    this.$toast.error(this.$t('There are some form errors'));
                },
                preserveScroll: true,
                preserveState: true,
            };

            this.$inertia.post(this.route('support.store'), this.form, afterRequest);
        },
        onVerify: function (response) {
            this.form['g-recaptcha-response'] = response;
        },
        removePic: function(){
            this.documentPhoto = null;
            this.form.file_id = null;
            this.uploaded = false;
        },
        upload: function(){
            let self = this;
            this.$refs.fileUploadForm.upload(this.uploadUrl, this.uploadHeaders, [this.documentPhoto]).then(function(){
                self.uploaded = true;
            });
        },
        onSelect: function(fileRecords){
            this.upload();
            this.uploaded = false;
        },
        onUpload: function(responses){
            let response = responses[0];
            if (response && !response.error) {
                this.form.file_id = response.data.uuid;
            }
        },
    }
})
</script>
