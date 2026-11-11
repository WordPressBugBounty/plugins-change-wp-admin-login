<template>
	<div class="aio-login__get-pro-shell">
		<div class="aio-login__get-pro-banner">
			<img
				class="aio-login__get-pro-banner-img"
				:src="asset('banner.png')"
				alt=""
				width="1200"
				height="500"
				decoding="async"
			>

			<!-- Invisible hit-area over Figma CTA so Upgrade stays clickable -->
			<a
				class="aio-login__get-pro-banner-cta"
				:href="pricingUrl"
				target="_blank"
				rel="noopener noreferrer"
				:aria-label="$t('Upgrade to PRO')"
			></a>
		</div>

		<div class="aio-login__get-pro-compare" aria-label="Free vs Pro comparison">
			<table class="aio-login__get-pro-table">
				<thead>
					<tr>
						<th scope="col">{{ $t('Feature') }}</th>
						<th scope="col">{{ $t('Free') }}</th>
						<th scope="col">{{ $t('Pro') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in comparisonRows" :key="row.feature">
						<th scope="row">{{ row.feature }}</th>
						<td>{{ row.free }}</td>
						<td>{{ row.pro }}</td>
					</tr>
					<tr class="aio-login__get-pro-table-cta-row">
						<th scope="row"></th>
						<td></td>
						<td>
							<a
								class="aio-login__get-pro-compare-cta"
								:href="comparisonCtaUrl"
								target="_blank"
								rel="noopener noreferrer"
							>
								{{ $t('Upgrade to PRO') }}
							</a>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<script>
import { t } from '../i18n.js';

export default {
	name: 'aio-login-get-pro',

	data: () => ( {
		assetsUrl: aio_login__app_object.assets_url,
		pricingUrl: ( aio_login__app_object && aio_login__app_object.get_pro_pricing_url )
			? aio_login__app_object.get_pro_pricing_url
			: 'https://aiologin.com/?utm_source=plugin&utm_medium=in-plugin&utm_campaign=upgrade&utm_content=dashboard_get-pro-card',
		comparisonCtaUrl: 'https://aiologin.com/?utm_source=plugin&utm_medium=in-plugin&utm_campaign=upgrade&utm_content=upgrade-pro_comparison-table',
		comparisonRows: [
			{ feature: t( 'Login Page Customization' ), free: t( 'Basic customization' ), pro: t( 'Advanced customization' ) },
			{ feature: t( 'Login Design Templates' ), free: t( 'Basic templates' ), pro: t( 'Premium templates + Google Fonts' ) },
			{ feature: t( 'Login Attempt Protection' ), free: t( 'Limit failed attempts' ), pro: t( 'Advanced IP & password protection' ) },
			{ feature: t( 'Spam & Bot Protection' ), free: t( 'Google reCAPTCHA' ), pro: t( 'reCAPTCHA + Turnstile + hCaptcha' ) },
			{ feature: t( 'Activity Logs' ), free: t( 'Login activity tracking' ), pro: t( 'Advanced monitoring + alerts' ) },
			{ feature: t( 'Two-Factor Authentication' ), free: t( 'Email 2FA' ), pro: t( 'App + Backup Codes' ) },
			{ feature: t( 'Social Login' ), free: '--', pro: t( 'Google, Apple, Microsoft & more' ) },
			{ feature: t( 'WooCommerce Integration' ), free: '--', pro: t( 'Social Login + CAPTCHA' ) },
			{ feature: t( 'Temporary Login Links' ), free: '--', pro: t( 'Expiring, limited-use access' ) },
			{ feature: t( 'Security Notifications' ), free: '--', pro: t( 'Slack + Webhook alerts' ) },
			{ feature: t( 'Multisite Compatibility' ), free: '--', pro: t( 'Included' ) },
		],
	} ),

	methods: {
		asset( file ) {
			return this.assetsUrl + 'images/get-pro/' + file + '?v=12';
		},
	},
};
</script>

<style scoped>
.aio-login__get-pro-shell {
	background: #fff;
	padding: 20px;
	box-sizing: border-box;
}

/* Figma 886:684 — full content width */
.aio-login__get-pro-banner {
	position: relative;
	overflow: hidden;
	border-radius: 10px;
	width: 100%;
	aspect-ratio: 1200 / 500;
	background: #141b34;
	line-height: 0;
}

.aio-login__get-pro-banner-img {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: cover;
	object-position: left center;
	border-radius: 10px;
	pointer-events: none;
	user-select: none;
}

/* Figma CTA 891:707 — measured on 1200×500 export */
.aio-login__get-pro-banner-cta {
	position: absolute;
	left: 4.33%;
	top: 73.4%;
	width: 19.17%;
	height: 10.6%;
	min-width: 140px;
	min-height: 40px;
	border-radius: 10px;
	z-index: 2;
	cursor: pointer;
	text-decoration: none;
	background: transparent;
}

.aio-login__get-pro-banner-cta:focus-visible {
	outline: 2px solid #ffc107;
	outline-offset: 3px;
}

/* Figma 953:663 — comparison table below banner */
.aio-login__get-pro-compare {
	margin-top: 16px;
	padding: 10px;
	border: 1px solid #f1f1f1;
	border-radius: 10px;
	background: #fff;
	box-sizing: border-box;
	overflow-x: auto;
}

.aio-login__get-pro-table {
	width: 100%;
	border-collapse: collapse;
	border: 1px solid #f1f1f1;
	border-radius: 10px;
	overflow: hidden;
	table-layout: fixed;
}

.aio-login__get-pro-table th,
.aio-login__get-pro-table td {
	padding: 10px;
	border-right: 1px solid #f1f1f1;
	border-bottom: 1px solid #f1f1f1;
	text-align: left;
	vertical-align: middle;
	font-size: 16px;
	line-height: 18px;
	color: #4a4a4a;
	word-break: break-word;
}

.aio-login__get-pro-table thead th {
	background: #f1f1f1;
	color: #313131;
	font-weight: 600;
	text-transform: uppercase;
}

.aio-login__get-pro-table tbody th {
	font-weight: 500;
	color: #4a4a4a;
	background: #fff;
}

.aio-login__get-pro-table th:last-child,
.aio-login__get-pro-table td:last-child {
	border-right: 0;
}

.aio-login__get-pro-table tr:last-child th,
.aio-login__get-pro-table tr:last-child td {
	border-bottom: 0;
}

.aio-login__get-pro-table col.feature,
.aio-login__get-pro-table th:first-child,
.aio-login__get-pro-table td:first-child {
	width: 34%;
}

.aio-login__get-pro-table th:nth-child(2),
.aio-login__get-pro-table td:nth-child(2),
.aio-login__get-pro-table th:nth-child(3),
.aio-login__get-pro-table td:nth-child(3) {
	width: 33%;
}

.aio-login__get-pro-table-cta-row td,
.aio-login__get-pro-table-cta-row th {
	height: 63px;
}

.aio-login__get-pro-compare-cta {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	padding: 15px 20px;
	border: 1px solid #000;
	border-radius: 10px;
	background: #ffc107;
	color: #000;
	font-size: 16px;
	font-weight: 600;
	line-height: 1;
	text-decoration: none;
	box-sizing: border-box;
}

.aio-login__get-pro-compare-cta:hover,
.aio-login__get-pro-compare-cta:focus {
	color: #000;
	opacity: 0.92;
}

.aio-login__get-pro-compare-cta:focus-visible {
	outline: 2px solid #141b34;
	outline-offset: 2px;
}

@media (max-width: 720px) {
	.aio-login__get-pro-shell {
		padding: 12px;
	}

	.aio-login__get-pro-banner-cta {
		left: 4%;
		top: 72%;
		width: 42%;
		height: 11%;
		min-width: 0;
	}

	.aio-login__get-pro-table th,
	.aio-login__get-pro-table td {
		font-size: 14px;
		line-height: 16px;
	}
}
</style>
