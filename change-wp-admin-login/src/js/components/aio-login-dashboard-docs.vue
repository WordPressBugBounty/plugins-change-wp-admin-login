<template>
	<section class="aio-login-dashboard-docs">
		<div class="aio-login-dashboard-docs__head">
			<h2>{{ $t('Guides and Documentation') }}</h2>
			<a :href="docsBaseUrl" target="_blank" rel="noopener noreferrer">{{ $t('View All') }}</a>
		</div>
		<div class="aio-login-dashboard-docs__grid">
			<article v-for="section in docSections" :key="section.title" class="aio-login-dashboard-docs__card">
				<h3>{{ section.title }}</h3>
				<ul>
					<li v-for="item in section.items" :key="item.label">
						<a :href="item.url" target="_blank" rel="noopener noreferrer">{{ item.label }}</a>
					</li>
				</ul>
				<a class="aio-login-dashboard-docs__more" :href="section.moreUrl" target="_blank" rel="noopener noreferrer">{{ $t('More →') }}</a>
			</article>
		</div>
	</section>
</template>

<script>
import { t } from '../i18n.js';

const u = ( path, content ) =>
	`https://aiologin.com/docs/${ path }?utm_source=plugin&utm_medium=in-plugin&utm_campaign=docs&utm_content=${ content }`;

export default {
	name: 'aio-login-dashboard-docs',
	data: () => ( {
		docsBaseUrl: 'https://aiologin.com/docs/?utm_source=plugin&utm_medium=in-plugin&utm_campaign=docs&utm_content=documentation_view-all',
		docSections: [
			{
				title: t( 'Getting Started' ),
				moreUrl: u( 'getting-started/', 'documentation_getting-started-more' ),
				items: [
					{ label: t( 'Installation and Activation Guide' ), url: u( 'getting-started/installation-and-activation-guide/', 'documentation_installation-guide' ) },
					{ label: t( 'AIO Login Pro Installation and Activation Guide' ), url: u( 'getting-started/aio-login-pro-installation-and-activation-guide/', 'documentation_pro-installation-guide' ) },
					{ label: t( 'AIO Login Dashboard' ), url: u( 'getting-started/aio-login-dashboard/', 'documentation_dashboard-guide' ) },
				],
			},
			{
				title: t( 'WordPress Login Protection' ),
				moreUrl: u( 'wordpress-login-protection/', 'documentation_login-protection-more' ),
				items: [
					{ label: t( 'Change your WP-Admin Login URL' ), url: u( 'wordpress-login-protection/change-your-wp-admin-login-url/', 'documentation_change-login-url' ) },
					{ label: t( 'Enabling Limit Login Attempts' ), url: u( 'wordpress-login-protection/enabling-limit-login-attempts/', 'documentation_limit-login-attempts' ) },
					{ label: t( 'Blocking WordPress IP Addresses' ), url: u( 'wordpress-login-protection/blocking-wordpress-ip-addresses/', 'documentation_block-ip-addresses' ) },
				],
			},
			{
				title: t( 'WordPress Login Security' ),
				moreUrl: u( 'wordpress-login-security/', 'documentation_login-security-more' ),
				items: [
					{ label: t( 'Setting Up Google reCAPTCHA' ), url: u( 'wordpress-login-security/setting-up-google-recaptcha/', 'documentation_google-recaptcha' ) },
					{ label: t( 'Two Factor Authentication' ), url: u( 'wordpress-login-security/two-factor-authentication/', 'documentation_two-factor-authentication' ) },
					{ label: t( 'Temporary Access' ), url: u( 'wordpress-login-security/temporary-access/', 'documentation_temporary-access' ) },
				],
			},
			{
				title: t( 'Activity Logs' ),
				moreUrl: u( 'wordpress-login-page-activity-log/', 'documentation_activity-logs-more' ),
				items: [
					{ label: t( 'Lockout Users Activity Logs' ), url: u( 'wordpress-login-page-activity-log/activity-logs-for-lockout-users/', 'documentation_lockout-logs' ) },
					{ label: t( 'Failed Login Attempts Logs' ), url: u( 'wordpress-login-page-activity-log/activity-logs-for-failed-login-attempts/', 'documentation_failed-login-logs' ) },
					{ label: t( 'User Enumeration Logs' ), url: u( 'wordpress-login-page-activity-log/logs-for-users-enumeration/', 'documentation_user-enumeration-logs' ) },
				],
			},
			{
				title: t( 'Social Login Apps' ),
				moreUrl: u( 'social-login-apps/', 'documentation_social-login-more' ),
				items: [
					{ label: t( 'Google Social Login App' ), url: u( 'social-login-apps/google-social-login-app/', 'documentation_google-social-login' ) },
					{ label: t( 'Microsoft Social Login App' ), url: u( 'social-login-apps/microsoft-social-login-app/', 'documentation_microsoft-social-login' ) },
					{ label: t( 'Facebook Social Login App' ), url: u( 'social-login-apps/facebook-social-login-app/', 'documentation_facebook-social-login' ) },
				],
			},
			{
				title: t( 'Integrations' ),
				moreUrl: u( 'integrations/', 'documentation_integrations-more' ),
				items: [
					{ label: t( 'WooCommerce Integration' ), url: u( 'integrations/aiologin-woocommerce-integrations/', 'documentation_woocommerce-integration' ) },
				],
			},
		],
	} ),
}
</script>

<style scoped>
.aio-login-dashboard-docs {
	width: 100%;
	box-sizing: border-box;
	overflow: hidden;
	border: 1px solid #dde3ee;
	border-radius: 10px;
	background: linear-gradient(180deg, #f8fbff 0%, #f4f8ff 100%);
	padding: 16px;
	margin-bottom: 24px;
}

.aio-login-dashboard-docs__head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	margin-bottom: 14px;
}

.aio-login-dashboard-docs__head h2 {
	margin: 0;
	font-size: 18px;
	line-height: 1.3;
	color: #1d2327;
}

.aio-login-dashboard-docs__head a,
.aio-login-dashboard-docs__more,
.aio-login-dashboard-docs__card a {
	color: #3858e9;
	text-decoration: none;
}

.aio-login-dashboard-docs__head a:hover,
.aio-login-dashboard-docs__more:hover,
.aio-login-dashboard-docs__card a:hover {
	text-decoration: underline;
}

.aio-login-dashboard-docs__grid {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 12px;
}

.aio-login-dashboard-docs__card {
	background: #fff;
	border: 1px solid #e6ecf5;
	border-radius: 10px;
	padding: 14px;
	box-sizing: border-box;
}

.aio-login-dashboard-docs__card h3 {
	margin: 0 0 10px;
	font-size: 15px;
	line-height: 1.3;
	color: #1d2327;
}

.aio-login-dashboard-docs__card ul {
	margin: 0 0 12px;
	padding-left: 18px;
}

.aio-login-dashboard-docs__card li {
	margin: 0 0 6px;
	line-height: 1.4;
}

.aio-login-dashboard-docs__more {
	font-weight: 600;
}

@media (max-width: 1100px) {
	.aio-login-dashboard-docs__grid {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}
}

@media (max-width: 720px) {
	.aio-login-dashboard-docs__grid {
		grid-template-columns: 1fr;
	}
}
</style>
