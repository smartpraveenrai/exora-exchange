<template>
    <div class="" :class="{'on-ramp-swap-hidden': !show}">
        <div id="swap-container" ref="swapPopup" class="table-components on-ramp-swap">
            <div class="flex components-filter__item swap-inner rounded-lg p-8 flex flex-col mt-10 md:mt-0 relative">
                <div class="w-full flex justify-between items-center mb-2 on-ramp-swap-header">
                    <div class=""><h4>{{ activeTab === 'buy' ? $t('Buy Crypto') : $t('Sell Crypto') }}</h4></div>
                    <div class="" @click="show = false">
                        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path fill-rule="evenodd" clip-rule="evenodd" d="M5.29289 5.29289C5.68342 4.90237 6.31658 4.90237 6.70711 5.29289L12 10.5858L17.2929 5.29289C17.6834 4.90237 18.3166 4.90237 18.7071 5.29289C19.0976 5.68342 19.0976 6.31658 18.7071 6.70711L13.4142 12L18.7071 17.2929C19.0976 17.6834 19.0976 18.3166 18.7071 18.7071C18.3166 19.0976 17.6834 19.0976 17.2929 18.7071L12 13.4142L6.70711 18.7071C6.31658 19.0976 5.68342 19.0976 5.29289 18.7071C4.90237 18.3166 4.90237 17.6834 5.29289 17.2929L10.5858 12L5.29289 6.70711C4.90237 6.31658 4.90237 5.68342 5.29289 5.29289Z" />
                        </svg>
                    </div>
                </div>

                <!-- Tab Switcher at Bottom -->
                <div class="w-full flex justify-center on-ramp-tabs">
                    <button
                        @click="switchTab('buy')"
                        class="on-ramp-tab px-6 py-4 mx-1 rounded-left on-ramp-tab-btn"
                        :class="{'on-ramp-tab--active': activeTab === 'buy'}"
                    >
                        {{ $t('Buy') }}
                    </button>
                    <button
                        @click="switchTab('sell')"
                        class="on-ramp-tab px-6 py-4 mx-1 rounded-right off-ramp-tab-btn"
                        :class="{'on-ramp-tab--active': activeTab === 'sell'}"
                    >
                        {{ $t('Sell') }}
                    </button>
                </div>

                <!-- Buy Tab Content -->
                <template v-if="activeTab === 'buy'">
                    <div class="pb-6 w-full">
                        <div class="">
                            <label>{{ $t('Spend:') }}</label>
                            <div class="swap-container-elements rounded filter-select w-full flex text-left mt-2 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200">
                               <t-rich-user-select
                                    v-model="quotePair"
                                    :options="quoteCurrencies"
                                    :placeholder="$t('Select fiat')"
                                    value-attribute="id"
                                    text-attribute="name"
                                    v-on:change="setupInitialData"
                                    :clearable="false"
                                    :hideSearchBox="true"
                                >
                                    <template
                                        slot="label"
                                        slot-scope="{ className, option, query }"
                                    >
                                        <div class="flex">
                                            <div class="flex flex-col">
                                                <div class="swap-label flex items-stretch">
                                                    <img :src="option.text.logo" width="28" />
                                                    <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                    <template
                                        slot="option"
                                        slot-scope="{ className, option, query }"
                                    >
                                        <div class="flex">
                                            <div class="flex flex-col">
                                                <div class="flex items-stretch pt-2 pb-2 pl-2">
                                                    <img :src="option.text.logo" width="28" />
                                                    <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </t-rich-user-select>
                                <div class="relative-right">
                                    <input placeholder="0.00" type="text" v-model="form.base_amount" @keyup="(e) => clearInput(e)" @input="handleInput" @paste.prevent @drop.prevent class="filter-select w-full flex text-left mt-1 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200" />
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="pb-6 w-full">
                        <label class="swap-block float-left">{{ $t('Receive:') }}</label>
                        <div class="swap-container-elements rounded filter-select w-full flex text-left mt-2 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200">
                            <t-rich-user-select
                                v-model="basePair"
                                :options="baseCurrencies"
                                v-on:change="setupInitialData"
                                :placeholder="$t('Select coin')"
                                value-attribute="id"
                                text-attribute="name"
                                :clearable="false"
                                :hideSearchBox="true"
                            >
                                <template
                                    slot="label"
                                    slot-scope="{ className, option, query }"
                                >
                                    <div class="flex">
                                        <div class="flex flex-col">
                                            <div class="swap-label flex items-stretch">
                                                <img :src="option.text.logo" width="28" />
                                                <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                                <template
                                    slot="option"
                                    slot-scope="{ className, option, query }"
                                >
                                    <div class="flex">
                                        <div class="flex flex-col">
                                            <div class="flex items-stretch pt-2 pb-2 pl-2">
                                                <img :src="option.text.logo" width="28" />
                                                <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </t-rich-user-select>
                            <div class="relative-right">
                                <input disabled placeholder="0.00" type="text" v-model="form.quote_amount"
                                       @paste.prevent @drop.prevent class="filter-select w-full flex text-left mt-1 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200" />
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Sell Tab Content -->
                <template v-if="activeTab === 'sell'">
                    <div class="pb-6 w-full">
                        <div class="">
                            <label>{{ $t('Sell:') }}</label>
                            <div class="swap-container-elements rounded filter-select w-full flex text-left mt-2 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200">
                               <t-rich-user-select
                                    v-model="sellBasePair"
                                    :options="sellBaseCurrencies"
                                    :placeholder="$t('Select coin')"
                                    value-attribute="id"
                                    text-attribute="name"
                                    v-on:change="setupSellData"
                                    :clearable="false"
                                    :hideSearchBox="true"
                                >
                                    <template
                                        slot="label"
                                        slot-scope="{ className, option, query }"
                                    >
                                        <div class="flex">
                                            <div class="flex flex-col">
                                                <div class="swap-label flex items-stretch">
                                                    <img :src="option.text.logo" width="28" />
                                                    <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                    <template
                                        slot="option"
                                        slot-scope="{ className, option, query }"
                                    >
                                        <div class="flex">
                                            <div class="flex flex-col">
                                                <div class="flex items-stretch pt-2 pb-2 pl-2">
                                                    <img :src="option.text.logo" width="28" />
                                                    <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </t-rich-user-select>
                                <div class="relative-right">
                                    <input placeholder="0.00" type="text" v-model="sellForm.crypto_amount" @keyup="(e) => clearSellInput(e)" @input="handleSellInput" @paste.prevent @drop.prevent class="filter-select w-full flex text-left mt-1 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200" />
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="pb-6 w-full">
                        <label class="swap-block float-left">{{ $t('Receive:') }}</label>
                        <div class="swap-container-elements rounded filter-select w-full flex text-left mt-2 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200">
                            <t-rich-user-select
                                v-model="sellQuotePair"
                                :options="sellQuoteCurrencies"
                                v-on:change="setupSellData"
                                :placeholder="$t('Select fiat')"
                                value-attribute="id"
                                text-attribute="name"
                                :clearable="false"
                                :hideSearchBox="true"
                            >
                                <template
                                    slot="label"
                                    slot-scope="{ className, option, query }"
                                >
                                    <div class="flex">
                                        <div class="flex flex-col">
                                            <div class="swap-label flex items-stretch">
                                                <img :src="option.text.logo" width="28" />
                                                <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                                <template
                                    slot="option"
                                    slot-scope="{ className, option, query }"
                                >
                                    <div class="flex">
                                        <div class="flex flex-col">
                                            <div class="flex items-stretch pt-2 pb-2 pl-2">
                                                <img :src="option.text.logo" width="28" />
                                                <span class="pt-1 ml-5">{{ option.text.name }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </t-rich-user-select>
                            <div class="relative-right">
                                <input disabled placeholder="0.00" type="text" v-model="sellForm.fiat_amount"
                                       @paste.prevent @drop.prevent class="filter-select w-full flex text-left mt-1 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200" />
                            </div>
                        </div>
                    </div>
                    <!-- Payment Method Dropdown for Sell -->
                    <div class="pb-6 w-full">
                        <label class="swap-block float-left">{{ $t('Payout Method:') }}</label>
                        <div class="swap-container-elements no-bordered-select rounded filter-select w-full flex text-left mt-2 justify-between items-center px-3 py-2 transition duration-100 ease-in-out focus:border-gray-200 focus:ring-2 focus:ring-gray-200 focus:outline-none focus:ring-opacity-10 disabled:opacity-50 disabled:cursor-not-allowed bg-white border-gray-200">
                            <select v-model="sellForm.payout_method" class="w-full bg-transparent border-0 focus:outline-none">
                                <option v-for="method in payoutMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
                            </select>
                        </div>
                    </div>
                </template>

                <div class="pb-8 w-full">
                    <div class="flex">
                        <strong>{{ $t('Payment Methods:') }}</strong>
                        <div class="ml-2">
                            <svg width="40" viewBox="0 0 200 120" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">
                                <g id="Rounded" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                    <g id="Large" transform="translate(-32.000000, -28.000000)">
                                        <g id="large/visa" transform="translate(32.000000, 28.000000)">
                                            <rect id="Background" fill="#25459A" x="0" y="0" width="200" height="120" rx="8"></rect>
                                            <g id="Logo" transform="translate(32.000000, 40.000000)" fill="#FFFFFF" fill-rule="nonzero">
                                                <path d="M68.2672516,27.2122001 C68.1919404,21.6403198 73.5588253,18.5307792 77.601826,16.6821648 C81.7558108,14.7851962 83.151042,13.5689046 83.1351871,11.8727915 C83.1034772,9.27654823 79.8215122,8.130928 76.7496247,8.08629345 C71.3906676,8.00818295 68.2751783,9.44392782 65.7978502,10.5300353 L63.8675158,2.05318951 C66.3527715,0.97824065 70.9546576,0.0409150083 75.7269836,0 C86.9284726,0 94.2574019,5.18876693 94.2970395,13.2341454 C94.3406403,23.4442997 79.2467723,24.0096708 79.3498288,28.5735539 C79.3855023,29.9572251 80.7926254,31.4338851 83.8764037,31.8095591 C85.4024382,31.9992559 89.6158792,32.1443183 94.3921687,30.0799701 L96.2670112,38.2815696 C93.6985165,39.1593824 90.3967329,40 86.2863494,40 C75.7428385,40 68.3267073,34.7405617 68.2672516,27.2122001 M114.282145,39.2932862 C112.236863,39.2932862 110.512642,38.1737028 109.743679,36.4552724 L93.7421172,0.602566485 L104.93568,0.602566485 L107.163294,6.37902176 L120.842112,6.37902176 L122.134286,0.602566485 L132,0.602566485 L123.390787,39.2932862 L114.282145,39.2932862 M115.847817,28.8413614 L119.078253,14.3128138 L110.231217,14.3128138 L115.847817,28.8413614 M54.6954535,39.2932862 L45.8721999,0.602566485 L56.538586,0.602566485 L65.3578762,39.2932862 L54.6954535,39.2932862 M38.915861,39.2932862 L27.8134648,12.958899 L23.3225632,35.3505672 C22.7953877,37.8501021 20.7144316,39.2932862 18.4035794,39.2932862 L0.253678458,39.2932862 L0,38.1699831 C3.72590236,37.4111957 7.95916162,36.187465 10.5236923,34.8781847 C12.0933277,34.0784823 12.5412287,33.3792076 13.0565131,31.4785195 L21.5626689,0.602566485 L32.8355053,0.602566485 L50.1173503,39.2932862 L38.915861,39.2932862" id="Shape" transform="translate(66.000000, 20.000000) scale(-1, 1) rotate(-180.000000) translate(-66.000000, -20.000000) "></path>
                                            </g>
                                        </g>
                                    </g>
                                </g>
                            </svg>
                        </div>
                        <div class="ml-1">
                            <svg width="40" viewBox="0 0 200 120" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">
                                <g id="Rounded" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                    <g id="Large" transform="translate(-32.000000, -404.000000)">
                                        <g id="large/mastercard" transform="translate(32.000000, 404.000000)">
                                            <rect id="Background" fill="#10427A" x="0" y="0" width="200" height="120" rx="8"></rect>
                                            <g id="Logo" transform="translate(52.000000, 20.000000)" fill-rule="nonzero">
                                                <g id="mastercard">
                                                    <rect id="Rectangle-path" fill="#FF5F00" x="36.444549" y="6.79534022" width="27.0118354" height="49.9501544"></rect>
                                                    <path d="M38.1595777,31.7704094 C38.1595777,21.621526 42.7901781,12.6199079 49.9075824,6.79533142 C44.6767188,2.55927578 38.0738258,-7.82864208e-06 30.8706697,-7.82864208e-06 C13.8060499,-7.82864208e-06 6.74147421e-07,14.2084287 6.74147421e-07,31.7704094 C6.74147421e-07,49.3323899 13.8060499,63.5408265 30.8706697,63.5408265 C38.0738258,63.5408265 44.6767188,60.9815429 49.9075824,56.7454874 C42.7901781,51.0091618 38.1595777,41.9192929 38.1595777,31.7704094 Z" id="Shape" fill="#EB001B"></path>
                                                    <path d="M99.900916,31.7704094 C99.900916,49.3323899 86.0948668,63.5408265 69.0302469,63.5408265 C61.8270906,63.5408265 55.2241973,60.9815429 49.9933344,56.7454874 C57.1964902,50.920911 61.7413387,41.9192929 61.7413387,31.7704094 C61.7413387,21.621526 57.1107383,12.6199079 49.9933344,6.79533142 C55.2241973,2.55927578 61.8270906,-7.82864208e-06 69.0302469,-7.82864208e-06 C86.0948668,-7.82864208e-06 99.900916,14.2966799 99.900916,31.7704094 Z" id="Shape" fill="#F79E1B"></path>
                                                </g>
                                            </g>
                                        </g>
                                    </g>
                                </g>
                            </svg>
                        </div>
                    </div>

                    <div class="mb-4 text-red-600">
                        {{ error }}
                    </div>

                    <!-- Buy Quote Info -->
                    <template v-if="activeTab === 'buy'">
                        <div class="">
                            {{ $t('Exchange Rate:') }}
                            <span v-if="quote && !processing && !error">1 <span v-if="baseCurrencies[basePair]">{{ baseCurrencies[basePair].name }}</span> = {{ quote.exchangeRate }} <span v-if="quoteCurrencies[quotePair]">{{ quoteCurrencies[quotePair].name }}</span></span>
                            <span v-else-if="!processing">{{ $t('N/A') }}</span>
                            <svg v-show="processing" class="animate-spin ml-2 h-4 w-4 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </div>
                        <div v-if="quote && quote.networkFee && !processing && !error">
                            {{ $t('Network Fee:') }}
                            <span>{{ quote.networkFee }} {{ quoteCurrencies[quotePair] ? quoteCurrencies[quotePair].name : '' }}</span>
                        </div>
                        <div v-if="quote && !processing && !error">
                            {{ $t('Processing Fee:') }}
                            <span>{{ quote.processingFee }} {{ quoteCurrencies[quotePair] ? quoteCurrencies[quotePair].name : '' }}</span>
                        </div>
                    </template>

                    <!-- Sell Quote Info -->
                    <template v-if="activeTab === 'sell'">
                        <div class="">
                            {{ $t('Exchange Rate:') }}
                            <span v-if="sellQuote && !sellProcessing && !error">1 <span v-if="sellBaseCurrencies[sellBasePair]">{{ sellBaseCurrencies[sellBasePair].name }}</span> = {{ sellQuote.exchangeRate }} <span v-if="sellQuoteCurrencies[sellQuotePair]">{{ sellQuoteCurrencies[sellQuotePair].name }}</span></span>
                            <span v-else-if="!sellProcessing">{{ $t('N/A') }}</span>
                            <svg v-show="sellProcessing" class="animate-spin ml-2 h-4 w-4 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </div>
                        <div v-if="sellQuote && !sellProcessing && !error">
                            {{ $t('Network Fee:') }}
                            <span>{{ sellQuote.networkFee || '0.00' }} {{ sellBaseCurrencies[sellBasePair] ? sellBaseCurrencies[sellBasePair].name : '' }}</span>
                        </div>
                        <div v-if="sellQuote && !sellProcessing && !error">
                            {{ $t('Processing Fee:') }}
                            <span>{{ sellQuote.processingFee || '0.00' }} {{ sellQuoteCurrencies[sellQuotePair] ? sellQuoteCurrencies[sellQuotePair].name : '' }}</span>
                        </div>
                    </template>
                </div>

                <div class="pb-2 w-full">
                    <div class="form-components__block">
                        <div class="form-components__block-item block-button">
                            <button v-if="activeTab === 'buy'" @click="submitExchange" :class="{'disabled': !quoted || !$page.props.user || processingCheckout}" class="form-components__block-button">{{ $t($page.props.user ? 'Buy' : 'Login to continue') }}</button>
                            <button v-if="activeTab === 'sell'" @click="submitSell" :class="{'disabled': !sellQuoted || !$page.props.user || sellProcessingCheckout}" class="form-components__block-button">{{ $t($page.props.user ? 'Sell' : 'Login to continue') }}</button>
                        </div>
                    </div>
                </div>


            </div>
        </div>
    </div>
</template>
<script>
export default {
    name: "OnRampSwap",
    mounted() {
        this.getCurrencies();
        this.getFiatCurrencies();
        this.getSellCurrencies();
        this.getSellFiatCurrencies();
        this.getPayoutMethods();

        this.$worker.$on('openBuyCryptoModal', () => {
            this.justOpened = true;
            this.show = true;
        });

        // Add click outside listener
        document.addEventListener('click', this.handleClickOutside);
    },
    beforeDestroy() {
        // Remove click outside listener
        document.removeEventListener('click', this.handleClickOutside);
    },
    data() {
        return {
            show: false,
            justOpened: false,
            activeTab: 'buy', // 'buy' or 'sell'
            processingCheckout: false,
            quoted: false,
            baseCurrencies: {},
            quoteCurrencies: {},
            currencies: {},
            reversed: false,
            processing: false,
            processing_balance: false,
            placingOrder: false,
            placedOrder: false,
            form: {
                quote_amount: '0.00',
                base_amount: 100.00,
                market_id: null,
            },
            basePair: null,
            quotePair: null,
            quote: null,
            selectedMarket: null,
            selectedMarketBase: null,
            error: null,
            balance: '0.00',
            exchangeState: false,
            selectedMarketDecimals: null,
            selectedMarketBaseDecimals: null,
            quoteDebounce: null,

            // Sell tab data
            sellBaseCurrencies: {},
            sellQuoteCurrencies: {},
            sellBasePair: null,
            sellQuotePair: null,
            sellForm: {
                crypto_amount: '0.00',
                fiat_amount: '0.00',
                payout_method: 'BANKCARD',
            },
            sellQuote: null,
            sellQuoted: false,
            sellProcessing: false,
            sellProcessingCheckout: false,
            sellQuoteDebounce: null,
            payoutMethods: [
                //{ id: 'BANKCARD', name: 'Bank Card' },
                { id: 'SEPA', name: 'SEPA Bank Transfer' },
                //{ id: 'SWIFT', name: 'SWIFT Bank Transfer' },
            ],
        }
    },
    watch: {
        basePair() {
            this.triggerQuote();
        },
        quotePair() {
            this.triggerQuote();
        },
        'form.base_amount'() {
            this.triggerQuote('base');
        },
        sellBasePair() {
            this.triggerSellQuote();
        },
        sellQuotePair() {
            this.triggerSellQuote();
        },
        'sellForm.crypto_amount'() {
            this.triggerSellQuote();
        },
    },
    methods: {
        handleClickOutside(event) {
            // Only handle if popup is visible
            if (!this.show) return;
            
            // Ignore if popup was just opened (prevents immediate close)
            if (this.justOpened) {
                this.justOpened = false;
                return;
            }
            
            // Check if click was outside the popup
            const popup = this.$refs.swapPopup;
            if (popup && !popup.contains(event.target)) {
                this.show = false;
            }
        },
        
        switchTab(tab) {
            this.activeTab = tab;
            this.error = null;
        },

        // ==================== BUY METHODS ====================
        getCurrencies() {
            axios.get(this.route('unlimit.currencies')).then((response) => {
                this.baseCurrencies = response.data;

                this.basePair = this.baseCurrencies[0];

                for (let currency in this.baseCurrencies) {
                    if(this.baseCurrencies[currency].name == this.$page.props.unlim_quote_pair) {
                        this.basePair = this.baseCurrencies[currency].id.toString();
                        break;
                    }
                }
            }).catch(error => {
                console.log(error);
            });
        },
        getFiatCurrencies() {
            axios.get(this.route('unlimit.fiatCurrencies')).then((response) => {
                this.quoteCurrencies = response.data;

                for (let currency in this.quoteCurrencies) {
                    if(this.quoteCurrencies[currency].name == this.$page.props.unlim_base_pair) {
                        this.quotePair = this.quoteCurrencies[currency].id.toString();
                        break;
                    }
                }
            }).catch(error => {
                console.log(error);
            });
        },
        setupInitialData() {
            this.triggerQuote();
        },
        triggerQuote(type = 'base') {
            if (this.quoteDebounce) clearTimeout(this.quoteDebounce);
            this.quoteDebounce = setTimeout(() => {
                this.fetchQuote(type);
            }, 400);
        },
        fetchQuote(type = 'base') {

            if(!this.show) return;

            this.error = null;
            this.quote = null;
            const amount = parseFloat(this.form.base_amount);
            if (!this.basePair || !this.quotePair || !amount || amount <= 0) {
                return;
            }

            if(this.$page.props.mode == "readonly") {
                return;
            }

            let quoteRoute = this.route('unlimit.quote');

            if(this.activeTab == "sell") {
                quoteRoute = this.route('unlimit.quote.offramp');
            }

            this.processing = true;
            axios.get(quoteRoute, {
                params: {
                    base_currency_id: this.basePair,
                    quote_currency_id: this.quotePair,
                    amount: amount
                }
            }).then((resp) => {
                if (resp.data && resp.data.success) {
                    this.quoted = true;
                    const res = resp.data.data;
                    this.quote = res;
                    this.form.base_amount = res.amountIn;
                    this.form.quote_amount = res.amountOut;
                } else if (resp.data && resp.data.error) {
                    this.error = resp.data.error;
                    this.quoted = false;
                }
            }).catch((e) => {
                this.error = this.$t('Failed to fetch quote.');
                this.quoted = false;
            }).finally(() => {
                this.processing = false;
            });
        },
        handleInput () {
            let value = this.form.base_amount;
            if (value === null || value === undefined) return;
            value = value.toString();
            value = value.replace(/[^0-9.]/g, '');
            const parts = value.split('.');
            if (parts.length > 2) {
                value = parts[0] + '.' + parts.slice(1).join('');
            }
            if (value.includes('.')) {
                const [int, dec] = value.split('.');
                value = int + '.' + dec.slice(0, 2);
            }
            this.form.base_amount = value;
        },
        clearInput ($event) {
            let formField = this.form.base_amount.toString();
            if(formField.charAt(0) == '.') {
                this.form.base_amount = 0;
                return;
            }
            if (/^0+\.\d+/.test( formField )) {
                this.form.base_amount = formField.replace(/^0+/, '0');
            }
            if (/^0+\d+/.test( formField )) {
                this.form.base_amount = formField.replace(/^0+/, '');
            }
        },
        submitExchange() {
            if(this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we disabled buying crypto functionality with your credit card.');
            }

            this.error = null;
            if (!this.$page.props.user) {
                return this.$inertia.visit(this.route('login'));
            }

            if(!this.$page.props.user.kyc_verified) {
                this.error = this.$t('Please complete KYC verification to proceed with the exchange.');
                return;
            }

            if (!this.basePair || !this.quotePair) {
                this.error = this.$t('Please select both Spend and Receive currencies.');
                return;
            }
            const amount = parseFloat(this.form.base_amount);
            if (!amount || amount <= 0) {
                this.error = this.$t('Please enter a valid amount.');
                return;
            }

            if(this.processingCheckout) {
                return;
            }

            this.processingCheckout = true;
            axios.post(this.route('unlimit.checkout'), {
                base_currency_id: this.basePair,
                quote_currency_id: this.quotePair,
                amount: amount
            }).then((response) => {
                if (response.data && response.data.success && response.data.redirect_url) {
                    window.location.href = response.data.redirect_url;
                } else if (response.data && response.data.error) {
                    this.error = response.data.error;
                } else {
                    this.error = this.$t('Unexpected response from payment gateway.');
                }
            }).catch((error) => {
                if (error.response && error.response.data && error.response.data.error) {
                    this.error = error.response.data.error;
                } else {
                    this.error = this.$t('Failed to initialize payment.');
                }
            }).finally(() => {
                this.processingCheckout = false;
            });
        },

        // ==================== SELL METHODS ====================
        getSellCurrencies() {
            axios.get(this.route('unlimit.offramp.currencies')).then((response) => {
                this.sellBaseCurrencies = response.data;
                if (Object.keys(this.sellBaseCurrencies).length > 0) {
                    this.sellBasePair = Object.keys(this.sellBaseCurrencies)[0];
                }
            }).catch(error => {
                console.log(error);
            });
        },
        getSellFiatCurrencies() {
            axios.get(this.route('unlimit.offramp.fiatCurrencies')).then((response) => {
                this.sellQuoteCurrencies = response.data;
                if (Object.keys(this.sellQuoteCurrencies).length > 0) {
                    this.sellQuotePair = Object.keys(this.sellQuoteCurrencies)[0];
                }
            }).catch(error => {
                console.log(error);
            });
        },
        getPayoutMethods() {
            axios.get(this.route('unlimit.offramp.payoutMethods')).then((response) => {
                if (response.data && response.data.length > 0) {
                    this.payoutMethods = response.data;
                    this.sellForm.payout_method = this.payoutMethods[0].id;
                }
            }).catch(error => {
                console.log(error);
            });
        },
        setupSellData() {
            this.triggerSellQuote();
        },
        triggerSellQuote() {
            if (this.sellQuoteDebounce) clearTimeout(this.sellQuoteDebounce);
            this.sellQuoteDebounce = setTimeout(() => {
                this.fetchSellQuote();
            }, 400);
        },
        fetchSellQuote() {
            this.error = null;
            this.sellQuote = null;
            const amount = parseFloat(this.sellForm.crypto_amount);
            if (!this.sellBasePair || !this.sellQuotePair || !amount || amount <= 0) {
                return;
            }

            if(this.$page.props.mode == "readonly") {
                return;
            }

            this.sellProcessing = true;
            axios.get(this.route('unlimit.offramp.quote'), {
                params: {
                    crypto_currency_id: this.sellBasePair,
                    fiat_currency_id: this.sellQuotePair,
                    amount: amount,
                    payout_method: this.sellForm.payout_method,
                }
            }).then((resp) => {
                if (resp.data && resp.data.success) {
                    this.sellQuoted = true;
                    const res = resp.data.data;
                    this.sellQuote = res;
                    this.sellForm.fiat_amount = res.amountOut || res.fiatAmount || '0.00';
                } else if (resp.data && resp.data.error) {
                    this.error = resp.data.error;
                    this.sellQuoted = false;
                }
            }).catch((e) => {
                this.error = this.$t('Failed to fetch sell quote.');
                this.sellQuoted = false;
            }).finally(() => {
                this.sellProcessing = false;
            });
        },
        handleSellInput() {
            let value = this.sellForm.crypto_amount;
            if (value === null || value === undefined) return;
            value = value.toString();
            value = value.replace(/[^0-9.]/g, '');
            const parts = value.split('.');
            if (parts.length > 2) {
                value = parts[0] + '.' + parts.slice(1).join('');
            }
            if (value.includes('.')) {
                const [int, dec] = value.split('.');
                value = int + '.' + dec.slice(0, 8);
            }
            this.sellForm.crypto_amount = value;
        },
        clearSellInput($event) {
            let formField = this.sellForm.crypto_amount.toString();
            if(formField.charAt(0) == '.') {
                this.sellForm.crypto_amount = 0;
                return;
            }
            if (/^0+\.\d+/.test(formField)) {
                this.sellForm.crypto_amount = formField.replace(/^0+/, '0');
            }
            if (/^0+\d+/.test(formField)) {
                this.sellForm.crypto_amount = formField.replace(/^0+/, '');
            }
        },
        submitSell() {
            if(this.$page.props.mode == "readonly") {
                return this.$toast.warning('In Demo Version we disabled selling crypto functionality.');
            }

            this.error = null;
            if (!this.$page.props.user) {
                return this.$inertia.visit(this.route('login'));
            }

            if(!this.$page.props.user.kyc_verified) {
                this.error = this.$t('Please complete KYC verification to proceed with the sale.');
                return;
            }

            if (!this.sellBasePair || !this.sellQuotePair) {
                this.error = this.$t('Please select both Sell and Receive currencies.');
                return;
            }
            const amount = parseFloat(this.sellForm.crypto_amount);
            if (!amount || amount <= 0) {
                this.error = this.$t('Please enter a valid amount.');
                return;
            }

            if(this.sellProcessingCheckout) {
                return;
            }

            this.sellProcessingCheckout = true;
            axios.post(this.route('unlimit.offramp.checkout'), {
                crypto_currency_id: this.sellBasePair,
                fiat_currency_id: this.sellQuotePair,
                amount: amount,
                payout_method: this.sellForm.payout_method,
            }).then((response) => {
                if (response.data && response.data.success && response.data.redirect_url) {
                    window.location.href = response.data.redirect_url;
                } else if (response.data && response.data.success) {
                    this.$toast.success(this.$t('Sell order initiated successfully.'));
                    this.show = false;
                } else if (response.data && response.data.error) {
                    this.error = response.data.error;
                } else {
                    this.error = this.$t('Unexpected response from payment gateway.');
                }
            }).catch((error) => {
                if (error.response && error.response.data && error.response.data.error) {
                    this.error = error.response.data.error;
                } else {
                    this.error = this.$t('Failed to initialize sale.');
                }
            }).finally(() => {
                this.sellProcessingCheckout = false;
            });
        },
    }
}
</script>
<style scoped>
.on-ramp-tabs {

}
.on-ramp-tab {
    margin: 0;
    width: 100%;
    background-color: var(--rows-color, #f3f4f6);
    color: var(--second-text-color, #6b7280);
    font-weight: 500;
    transition: all 0.15s ease;
    margin-bottom: 20px;
    margin-top: 0;
}
.on-ramp-tab:hover {
    background-color: var(--border-line-color, #e5e7eb);
}
.on-ramp-tab--active {

    &.on-ramp-tab-btn {
        background-color: var(--green-color, #3b82f6);
    }

    &.off-ramp-tab-btn {
        background-color: var(--red-color, #3b82f6);
    }

    color: #fff;
}
.on-ramp-tab--active:hover {

    &.on-ramp-tab-btn {
        background-color: var(--green-color);
    }

    &.off-ramp-tab-btn {
        background-color: var(--red-color);
    }
}

.rounded-left {
    border-top-left-radius: 9999px;
    border-bottom-left-radius: 9999px;
}

.rounded-right {
    border-top-right-radius: 9999px;
    border-bottom-right-radius: 9999px;
}
</style>
