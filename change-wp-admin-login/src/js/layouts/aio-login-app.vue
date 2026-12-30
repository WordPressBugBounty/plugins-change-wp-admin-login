<template>
	<div class="aio-login-shell">
		<div class="container aio-login-layout">
			<div class="aio-login-layout__shell">
				<aio-login-tabs
					:assets-url="assets_url"
					:tabs="tabs"
					v-on:open-pro="openProPopup"
				></aio-login-tabs>

				<div class="aio-login-layout__main">
					<div class="aio-login__container">
						<div
							v-if="hasSubTabs() && getActiveTab() === '2fa'"
							class="aio-login-layout__notice"
						>
							<aio-login-network-notice
								feature="two_factor_authentication"
								:inline="true"
							/>
						</div>

						<div class="aio-login__content-wrapper">
							<div v-if="hasSubTabs()">
								<router-view></router-view>
							</div>

							<div v-else>
								<router-view v-if="!isDashboard() && !isGetPro()"></router-view>

								<aio-login-dashboard
									v-if="isDashboard()"
								></aio-login-dashboard>

								<aio-login-getpro
									v-if="isGetPro()"
								></aio-login-getpro>
							</div>
						</div>
					</div>

					<div v-if="! hasSubTabs() && isDashboard()" class="aio-login-layout__below">
						<aio-login-recent-activity class="mt-25"></aio-login-recent-activity>
						<aio-login-dashboard-docs></aio-login-dashboard-docs>
					</div>
				</div>
			</div>
		</div>

		<aio-login-pro-popup v-if="popup" v-on:close-popup="closePopup" />
	</div>
</template>

<script>

export default {
	name: 'aio-login-app',

	data: () => ( {
		version: window.aio_login__app_object.version,
		pro_version: window.aio_login__app_object.pro_version || '',
		assets_url: window.aio_login__app_object.assets_url,
		tabs: [],
		sub_tabs: [],
		popup: false,
		current_is_pro: window.aio_login__app_object.has_pro === 'true' || window.aio_login__app_object.has_pro === true,
	} ),

	computed: {
		show_pro_version() {
			return this.has_pro_enabled && !! this.pro_version;
		},

		show_network_license() {
			const o = window.aio_login__app_object || {};
			const licensed = o.has_active_license === true || o.has_active_license === 'true';
			const networkAdmin = o.is_network_admin === true || o.is_network_admin === 'true';
			return (
				licensed
				&& ( o.is_multisite === true || o.is_multisite === 'true' )
				&& networkAdmin
			);
		},

		has_pro_enabled() {
			return window.aio_login__app_object.has_pro === 'true' || window.aio_login__app_object.has_pro === true;
		},
	},

	watch: {
		$route() {
			this.getSubTabs();
			this.syncCurrentTabAccess();
		},
	},

	methods: {
		getActiveSubTabSlug() {
			if ( typeof this.$route === 'undefined' || ! this.$route.path ) {
				return '';
			}
			return String( this.$route.path ).replace( /^\/+|\/+$/g, '' );
		},

		getActiveSubTabConfig() {
			if ( ! this.sub_tabs.length ) {
				return null;
			}
			let slug = this.getActiveSubTabSlug();
			if ( ! slug && this.sub_tabs[0] && this.sub_tabs[0].slug ) {
				slug = this.sub_tabs[0].slug;
			}
			if ( ! slug ) {
				return null;
			}
			return this.sub_tabs.find( ( st ) => st.slug === slug ) || null;
		},

		syncCurrentTabAccess() {
			const activeTab = this.getActiveTabConfig();
			if ( activeTab && activeTab['is-pro'] === true ) {
				this.current_is_pro = false;
				return;
			}
			if ( this.hasSubTabs() ) {
				const sub = this.getActiveSubTabConfig();
				if ( sub && sub['is-pro'] === true ) {
					this.current_is_pro = false;
					return;
				}
			}
			this.current_is_pro = true;
		},

		getActiveTabConfig() {
			const activeSlug = this.getActiveTab();
			return this.tabs.find( ( tab ) => tab.slug === activeSlug ) || null;
		},

		getTabs() {
			this.tabs = Object.values( window.aio_login__object.tabs );
			this.getSubTabs();
			this.syncCurrentTabAccess();
		},

		getSubTabs() {
			this.sub_tabs = this.tabs.filter( ( tab ) => tab.slug === this.getActiveTab() );
			try {
				this.sub_tabs = Object.values( this.sub_tabs[0]['sub-tabs'] );
			} catch ( e ) {
				this.sub_tabs = [];
			}
		},

		getActiveTab() {
			var location = window.location.href;
			var url = new URL( location );
			if ( ! url.searchParams.get( 'tab' ) ) {
				return 'dashboard';
			}
			return url.searchParams.get( 'tab' );
		},

		hasSubTabs() {
			return this.sub_tabs.length > 0;
		},

		isDashboard() {
			return this.getActiveTab() === 'dashboard';
		},

		isGetPro() {
			return this.getActiveTab() === 'getpro';
		},

		closePopup() {
			this.popup = false;
		},

		openProPopup() {
			this.popup = true;
		},
	},

	mounted() {
		this.getTabs();

		document.body.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '.aio-login__popup-wrapper' ) && ! e.target.closest( '.aio-login__popup-container' ) ) {
				this.popup = false;
			}
		}.bind( this ) );
	},
};
</script>

<style scoped>
.aio-login-shell {
	width: 100%;
	max-width: 100%;
	padding-top: 12px;
}

.aio-login-layout {
	box-sizing: border-box;
}

.aio-login-layout__shell {
	display: flex;
	align-items: flex-start;
	gap: 16px;
	width: 100%;
	overflow: visible;
	box-sizing: border-box;
	isolation: isolate;
}

.aio-login-layout__shell :deep(.aio-login-sidebar) {
	z-index: 2;
}

.aio-login-layout__main {
	flex: 1 1 auto;
	min-width: 0;
	display: flex;
	flex-direction: column;
	background: #fff;
	border: 1px solid #ebe8eb;
	border-radius: 10px;
	overflow: visible;
}

.aio-login-layout__notice {
	padding: 16px 25px 0;
}

.aio-login-layout__below {
	padding: 0 25px 25px;
}

.aio-login__container {
	background: transparent;
	border-radius: 0;
	max-width: 100%;
	overflow: visible;
	border: none;
	flex: 1 1 auto;
}

.aio-login__content-wrapper {
	padding: 25px;
}

@media screen and (max-width: 782px) {
	.aio-login-shell {
		padding-top: 8px;
	}

	.aio-login-layout__shell {
		flex-direction: column;
		gap: 0;
	}

	.aio-login-layout__shell :deep(.aio-login-nav-wrap) {
		padding: 0;
		box-sizing: border-box;
	}

	.aio-login-layout__main {
		width: 100%;
	}

	.aio-login__content-wrapper {
		padding: 16px;
	}

	.aio-login-layout__below {
		padding: 0 16px 16px;
	}

	.aio-login-layout__notice {
		padding: 12px 16px 0;
	}
}
</style>
