<template>
	<div
		class="aio-login-nav-wrap"
		:class="{ 'is-collapsed': navCollapsed, 'is-mobile': isMobileView }"
	>
		<button
			v-if="isMobileView && !mobileMenuOpen"
			type="button"
			class="aio-login-sidebar__menu-btn"
			:aria-expanded="'false'"
			aria-controls="aio-login-sidebar-panel"
			@click="toggleMobileMenu"
		>
			<span class="dashicons dashicons-menu" aria-hidden="true"></span>
			<span class="aio-login-sidebar__menu-btn-text">{{ $t( 'Menu' ) }}</span>
		</button>

		<Transition name="aio-mobile-backdrop">
			<div
				v-if="isMobileView && mobileMenuOpen"
				class="aio-login-sidebar__backdrop"
				:style="mobileOverlayStyle"
				aria-hidden="true"
				@click="closeMobileMenu"
			></div>
		</Transition>

		<!-- Reserves layout width while the real sidebar is position:fixed. -->
		<div
			v-if="!isMobileView"
			class="aio-login-sidebar__spacer"
			aria-hidden="true"
		></div>

		<aside
			id="aio-login-sidebar-panel"
			ref="sidebarPanel"
			class="aio-login-sidebar"
			:class="{
				'is-collapsed': navCollapsed,
				'is-mobile': isMobileView,
				'is-mobile-open': isMobileView && mobileMenuOpen,
				'is-fixed': !isMobileView,
			}"
			:style="sidebarFixedStyle"
			:aria-hidden="isMobileView && !mobileMenuOpen ? 'true' : 'false'"
			:aria-expanded="isMobileView ? ( mobileMenuOpen ? 'true' : 'false' ) : ( showNavLabels ? 'true' : 'false' )"
		>
			<div class="aio-login-sidebar__top">
				<div class="aio-login-sidebar__brand" :class="{ 'is-collapsed': navCollapsed }">
					<img
						class="aio-login-sidebar__brand-logo"
						:src="assetsUrl + 'images/nav/logo.svg'"
						width="27"
						height="35"
						alt=""
					/>
					<div class="aio-login-sidebar__brand-text" v-if="showNavLabels">
						<span class="aio-login-sidebar__brand-name">AIO Login</span>
					</div>
					<button
						v-if="isMobileView && mobileMenuOpen"
						type="button"
						class="aio-login-sidebar__toggle aio-login-sidebar__toggle--close"
						@click="closeMobileMenu"
						:aria-label="$t( 'Close navigation' )"
						:title="$t( 'Close navigation' )"
					>
						<svg
							class="aio-login-sidebar__close-icon"
							width="28"
							height="28"
							viewBox="0 0 24 24"
							fill="none"
							xmlns="http://www.w3.org/2000/svg"
							aria-hidden="true"
						>
							<path
								d="M6.4 6.4L17.6 17.6M17.6 6.4L6.4 17.6"
								stroke="currentColor"
								stroke-width="2.4"
								stroke-linecap="round"
							/>
						</svg>
					</button>
					<button
						v-else-if="!isMobileView && showNavLabels"
						type="button"
						class="aio-login-sidebar__toggle"
						@click="toggleCollapse"
						:aria-label="'Collapse navigation'"
						title="Collapse navigation"
					>
						<img
							class="aio-login-sidebar__toggle-icon"
							:src="assetsUrl + 'images/nav/collapse.svg'"
							width="22"
							height="22"
							alt=""
						/>
					</button>
				</div>
				<button
					v-if="!isMobileView && navCollapsed"
					type="button"
					class="aio-login-sidebar__toggle aio-login-sidebar__toggle--edge"
					@click="toggleCollapse"
					:aria-label="'Expand navigation'"
					title="Expand navigation"
				>
					<img
						class="aio-login-sidebar__toggle-icon"
						:src="assetsUrl + 'images/nav/expand.svg'"
						width="22"
						height="22"
						alt=""
					/>
				</button>

				<nav class="aio-login-sidebar__main" aria-label="AIO Login sections">
					<div
						v-for="( tab, t ) in navTabs"
						:key="t"
						class="aio-login-sidebar__group"
						:class="{
							'has-children': hasTabSubTabs( tab ),
							'is-open': hasTabSubTabs( tab ) && isGroupOpen( tab ),
							'is-flyout-visible': navCollapsed && hasTabSubTabs( tab ) && isFlyoutVisible( tab ),
						}"
						@mouseenter="onGroupPointerEnter( tab, $event )"
						@mouseleave="onGroupPointerLeave"
						@click="onGroupTap( tab )"
					>
						<a
							v-if="!hasTabSubTabs( tab )"
							:href="getHref( tab )"
							:class="getMainItemClasses( tab )"
							:title="navCollapsed ? tab.title : ''"
							:target="tab.external ? '_blank' : undefined"
							:rel="tab.external ? 'noopener noreferrer' : undefined"
							@click="onSimpleLinkClick( tab, $event )"
						>
							<span class="aio-login-sidebar__icon-wrap">
								<img
									class="aio-login-sidebar__icon"
									alt=""
									width="20"
									height="20"
									:src="getSrc( tab )"
								/>
							</span>
							<span v-if="showNavLabels" class="aio-login-sidebar__label">{{ tab.title }}</span>
						</a>

						<div
							v-else
							class="aio-login-sidebar__header"
							:class="{ 'is-active': activeTab( tab ) }"
						>
							<a
								:href="getHref( tab )"
								:class="getMainItemClasses( tab )"
								@click="onMainTabClick( tab, $event )"
							>
								<span class="aio-login-sidebar__icon-wrap">
									<img
										class="aio-login-sidebar__icon"
										alt=""
										width="20"
										height="20"
										:src="getSrc( tab )"
									/>
								</span>
								<span v-if="showNavLabels" class="aio-login-sidebar__label">{{ tab.title }}</span>
							</a>
							<button
								v-if="showNavLabels"
								type="button"
								class="aio-login-sidebar__chevron"
								:class="{ 'is-open': isGroupOpen( tab ) }"
								:aria-expanded="isGroupOpen( tab )"
								:aria-label="isGroupOpen( tab ) ? 'Collapse ' + tab.title : 'Expand ' + tab.title"
								@click.stop="toggleGroup( tab.slug )"
							>
								<img
									class="aio-login-sidebar__chevron-icon"
									:src="assetsUrl + 'images/nav/chevron.svg'"
									width="10"
									height="6"
									alt=""
								/>
							</button>
						</div>

						<Transition name="aio-sidebar-dropdown">
							<div
								v-if="hasTabSubTabs( tab ) && showNavLabels && isGroupOpen( tab )"
								class="aio-login-sidebar__dropdown"
							>
								<div class="aio-login-sidebar__dropdown-panel">
									<a
										v-for="( subTab, index ) in getTabSubTabs( tab )"
										:key="index"
										:href="getSubHref( tab, subTab )"
										class="aio-login-sidebar__child-item"
										:class="{ 'is-active': isSubTabActive( tab, subTab ) }"
										@click="onSubTabClick( tab, subTab, $event )"
									>
										<span class="aio-login-sidebar__child-label">{{ subTab.title }}</span>
									</a>
								</div>
							</div>
						</Transition>

						<Transition name="aio-sidebar-flyout">
							<div
								v-if="navCollapsed && hasTabSubTabs( tab ) && isFlyoutVisible( tab )"
								class="aio-login-sidebar__flyout"
								role="menu"
								:aria-label="tab.title"
								:style="flyoutStyle"
								@mouseenter="onFlyoutPointerEnter"
								@mouseleave="onGroupPointerLeave"
							>
								<p class="aio-login-sidebar__flyout-heading">{{ tab.title }}</p>
								<div class="aio-login-sidebar__flyout-panel">
									<a
										v-for="( subTab, index ) in getTabSubTabs( tab )"
										:key="'flyout-' + index"
										:href="getSubHref( tab, subTab )"
										class="aio-login-sidebar__child-item"
										:class="{ 'is-active': isSubTabActive( tab, subTab ) }"
										role="menuitem"
										@click="onSubTabClick( tab, subTab, $event )"
									>
										<span class="aio-login-sidebar__child-label">{{ subTab.title }}</span>
									</a>
								</div>
							</div>
						</Transition>
					</div>
				</nav>
			</div>

			<div class="aio-login-sidebar__footer">
				<a
					v-if="showUpgradeCta"
					class="aio-login-sidebar__footer-link"
					:class="{ 'is-icon-only': navCollapsed }"
					:href="feedbackUrl"
					target="_blank"
					rel="noopener noreferrer"
					:title="$t( 'Share your Feedback' )"
					@click="closeMobileMenu"
				>
					<img
						class="aio-login-sidebar__footer-icon"
						:src="assetsUrl + 'images/nav/feedback.svg'"
						width="23"
						height="23"
						alt=""
					/>
					<span v-if="showNavLabels">{{ $t( 'Share your Feedback' ) }}</span>
				</a>
				<a
					v-if="showUpgradeCta"
					class="aio-login-sidebar__upgrade"
					:class="{ 'is-icon-only': navCollapsed }"
					:href="upgradeHref"
					target="_blank"
					rel="noopener noreferrer"
					:title="$t( 'Upgrade Now' )"
					@click="closeMobileMenu"
				>
					<img
						class="aio-login-sidebar__footer-icon"
						:src="assetsUrl + 'images/nav/upgrade.svg'"
						width="23"
						height="23"
						alt=""
					/>
					<span v-if="showNavLabels" class="aio-login-sidebar__upgrade-label">{{ $t( 'Upgrade Now' ) }}</span>
					<img
						v-if="showNavLabels"
						class="aio-login-sidebar__upgrade-arrow"
						:src="assetsUrl + 'images/nav/chevron-right.svg'"
						width="9"
						height="15"
						alt=""
					/>
				</a>
				<a
					v-else
					class="aio-login-sidebar__upgrade"
					:class="{ 'is-icon-only': navCollapsed }"
					:href="feedbackUrl"
					target="_blank"
					rel="noopener noreferrer"
					:title="$t( 'Share your Feedback' )"
					@click="closeMobileMenu"
				>
					<img
						class="aio-login-sidebar__footer-icon"
						:src="assetsUrl + 'images/nav/feedback.svg'"
						width="23"
						height="23"
						alt=""
					/>
					<span v-if="showNavLabels" class="aio-login-sidebar__upgrade-label">{{ $t( 'Share your Feedback' ) }}</span>
					<img
						v-if="showNavLabels"
						class="aio-login-sidebar__upgrade-arrow"
						:src="assetsUrl + 'images/nav/chevron-right.svg'"
						width="9"
						height="15"
						alt=""
					/>
				</a>
			</div>
		</aside>
	</div>
</template>

<script>
const STORAGE_KEY = 'aio_login_sidebar_collapsed';
const OPEN_GROUPS_KEY = 'aio_login_sidebar_open_groups';
const MOBILE_MQ = '(max-width: 782px)';
const FEEDBACK_URL = 'https://wordpress.org/support/plugin/change-wp-admin-login/reviews/#new-post';

export default {
	name: 'aio-login-tabs',

	props: {
		tabs: {
			type: Array,
			required: true,
		},
		assetsUrl: {
			type: String,
			required: true,
		},
	},

	data: () => ( {
		test_tab: {},
		isCollapsed: false,
		isMobileView: false,
		mobileMediaQuery: null,
		mobileMenuOpen: false,
		mobileMenuTop: 0,
		openGroups: {},
		hoveredFlyoutSlug: null,
		hoverCloseTimer: null,
		flyoutStyle: {},
		fixedLeft: 0,
		fixedTop: 32,
		fixedHeight: 0,
	} ),

	computed: {
		hasPro() {
			const h = window.aio_login__app_object && window.aio_login__app_object.has_pro;
			return h === 'true' || h === true;
		},

		showUpgradeCta() {
			return ! this.hasPro;
		},

		upgradeHref() {
			const o = window.aio_login__app_object || {};
			return o.nav_upgrade_url
				|| o.get_pro_pricing_url
				|| 'https://aiologin.com/pricing/?utm_source=plugin&utm_medium=in-plugin&utm_campaign=upgrade&utm_content=nav_upgrade-now';
		},

		feedbackUrl() {
			return FEEDBACK_URL;
		},

		customizeUrl() {
			const o = window.aio_login__app_object || {};
			return o.login_customizer_url || '#';
		},

		navTabs() {
			const items = ( this.tabs || [] ).filter( ( tab ) => 'getpro' !== tab.slug );
			const o = window.aio_login__app_object || {};
			const isLimited = o.is_limited_user === 'true' || o.is_limited_user === true;

			/* Limited roles only manage their own 2FA; Customize is admin-only. */
			if ( ! isLimited ) {
				items.push( {
					title: this.$t ? this.$t( 'Customize' ) : 'Customize',
					slug: 'customize',
					icon: 'customize',
					external: true,
					href: this.customizeUrl,
				} );
			}

			const licenseUrl = o.license_url || '';
			if ( licenseUrl && ! isLimited ) {
				items.push( {
					title: this.$t ? this.$t( 'License' ) : 'License',
					slug: 'license',
					icon: 'security',
					href: licenseUrl,
				} );
			}
			return items;
		},

		navCollapsed() {
			return this.isCollapsed && ! this.isMobileView;
		},

		showNavLabels() {
			return this.isMobileView || ! this.navCollapsed;
		},

		mobileOverlayStyle() {
			if ( ! this.isMobileView ) {
				return {};
			}
			return {
				top: `${ this.mobileMenuTop }px`,
			};
		},

		sidebarFixedStyle() {
			if ( this.isMobileView ) {
				return this.mobileOverlayStyle;
			}
			const height = this.fixedHeight > 0
				? this.fixedHeight
				: Math.max( 320, window.innerHeight - 44 );
			return {
				top: `${ this.fixedTop }px`,
				left: `${ this.fixedLeft }px`,
				height: `${ height }px`,
				minHeight: `${ height }px`,
				maxHeight: `${ height }px`,
			};
		},
	},

	watch: {
		test_tab() {
			if ( this.$parent && typeof this.$parent.syncCurrentTabAccess === 'function' ) {
				this.$parent.syncCurrentTabAccess();
			}
		},

		$route() {
			this.ensureActiveGroupOpen();
			this.closeMobileMenu();
		},
	},

	mounted() {
		this.loadCollapsedState();
		this.loadOpenGroups();
		this.ensureActiveGroupOpen();
		this.initMobileLayout();
		this.$nextTick( () => {
			this.updateFixedPosition();
		} );
		document.addEventListener( 'keydown', this.onDocumentKeydown );
		window.addEventListener( 'resize', this.onWindowResize );
		window.addEventListener( 'scroll', this.onWindowScroll, true );
	},

	beforeUnmount() {
		this.clearHoverCloseTimer();
		this.closeMobileMenu();
		this.clearMobileMenuOffset();
		document.removeEventListener( 'keydown', this.onDocumentKeydown );
		window.removeEventListener( 'resize', this.onWindowResize );
		window.removeEventListener( 'scroll', this.onWindowScroll, true );
		if ( this.mobileMediaQuery ) {
			this.mobileMediaQuery.removeEventListener( 'change', this.onMobileLayoutChange );
		}
		if ( typeof document !== 'undefined' ) {
			document.body.style.removeProperty( '--aio-login-sidebar-foot-offset' );
			document.body.style.removeProperty( '--aio-login-notice-offset' );
		}
	},

	methods: {
		initMobileLayout() {
			if ( typeof window === 'undefined' || ! window.matchMedia ) {
				return;
			}
			this.mobileMediaQuery = window.matchMedia( MOBILE_MQ );
			this.onMobileLayoutChange();
			this.mobileMediaQuery.addEventListener( 'change', this.onMobileLayoutChange );
		},

		onMobileLayoutChange() {
			this.isMobileView = this.mobileMediaQuery && this.mobileMediaQuery.matches;
			if ( this.isMobileView ) {
				this.hoveredFlyoutSlug = null;
				this.clearHoverCloseTimer();
				this.updateMobileMenuOffset();
			} else {
				this.closeMobileMenu();
				this.clearMobileMenuOffset();
				this.$nextTick( () => {
					this.updateFixedPosition();
				} );
			}
		},

		onWindowResize() {
			if ( this.isMobileView ) {
				this.updateMobileMenuOffset();
				return;
			}
			this.updateFixedPosition();
		},

		onWindowScroll() {
			if ( this.isMobileView ) {
				this.updateMobileMenuOffset();
				return;
			}
			this.updateFixedPosition();
			this.repositionOpenFlyout();
		},

		repositionOpenFlyout() {
			if ( ! this.navCollapsed || ! this.hoveredFlyoutSlug || ! this.$el ) {
				return;
			}
			const group = this.$el.querySelector(
				`.aio-login-sidebar__group.is-flyout-visible`
			);
			if ( group ) {
				this.positionFlyout( group );
			}
		},

		getAdminBarOffset() {
			const bar = document.getElementById( 'wpadminbar' );
			if ( ! bar ) {
				return 0;
			}
			const style = window.getComputedStyle( bar );
			if ( style.display === 'none' || style.visibility === 'hidden' ) {
				return 0;
			}
			return Math.round( bar.getBoundingClientRect().height || 0 );
		},

		updateFixedPosition() {
			if ( this.isMobileView || typeof window === 'undefined' ) {
				return;
			}

			const spacer = this.$el && this.$el.querySelector
				? this.$el.querySelector( '.aio-login-sidebar__spacer' )
				: null;
			const adminOffset = this.getAdminBarOffset();
			const topGap = 12;
			const bottomGap = 12;
			const sidebarWidth = this.navCollapsed ? 78 : 280;

			/* Full viewport height so footer CTAs stay pinned to the screen bottom. */
			this.fixedTop = adminOffset + topGap;
			this.fixedHeight = Math.max(
				320,
				window.innerHeight - this.fixedTop - bottomGap
			);

			if ( spacer ) {
				const rect = spacer.getBoundingClientRect();
				this.fixedLeft = Math.round( rect.left );
			}

			/* Keep "#wpfooter Thank you..." clear of the fixed sidebar. */
			document.body.style.setProperty(
				'--aio-login-sidebar-foot-offset',
				`${ sidebarWidth + 16 }px`
			);
			document.body.style.setProperty(
				'--aio-login-notice-offset',
				`${ sidebarWidth + 16 }px`
			);
		},

		updateMobileMenuOffset() {
			if ( typeof window === 'undefined' ) {
				return;
			}
			/* Drawer sits just below the WP admin bar so the in-panel ✕ is the only close control. */
			const top = this.getAdminBarOffset() + 12;
			this.mobileMenuTop = Math.max( 0, top );
			document.documentElement.style.setProperty(
				'--aio-login-mobile-menu-top',
				`${ this.mobileMenuTop }px`
			);
		},

		clearMobileMenuOffset() {
			this.mobileMenuTop = 0;
			if ( typeof document !== 'undefined' ) {
				document.documentElement.style.removeProperty( '--aio-login-mobile-menu-top' );
			}
		},

		onDocumentKeydown( event ) {
			if ( 'Escape' === event.key && this.isMobileView && this.mobileMenuOpen ) {
				this.closeMobileMenu();
			}
		},

		toggleMobileMenu() {
			if ( ! this.mobileMenuOpen ) {
				this.updateMobileMenuOffset();
			}
			this.mobileMenuOpen = ! this.mobileMenuOpen;
			this.syncMobileMenuBodyClass();
			if ( this.mobileMenuOpen ) {
				this.$nextTick( () => {
					this.updateMobileMenuOffset();
				} );
			}
		},

		closeMobileMenu() {
			if ( ! this.mobileMenuOpen ) {
				return;
			}
			this.mobileMenuOpen = false;
			this.syncMobileMenuBodyClass();
		},

		syncMobileMenuBodyClass() {
			if ( typeof document === 'undefined' ) {
				return;
			}
			document.body.classList.toggle(
				'aio-login-mobile-nav-open',
				this.isMobileView && this.mobileMenuOpen
			);
		},

		onGroupTap( tab ) {
			if ( ! this.isMobileView || ! this.hasTabSubTabs( tab ) ) {
				return;
			}
			if ( this.activeTab( tab ) ) {
				this.toggleGroup( tab.slug );
			}
		},

		loadCollapsedState() {
			try {
				this.isCollapsed = window.localStorage.getItem( STORAGE_KEY ) === '1';
			} catch ( e ) {
				this.isCollapsed = false;
			}
		},

		loadOpenGroups() {
			try {
				const raw = window.localStorage.getItem( OPEN_GROUPS_KEY );
				if ( raw ) {
					this.openGroups = JSON.parse( raw ) || {};
				}
			} catch ( e ) {
				this.openGroups = {};
			}
		},

		saveOpenGroups() {
			try {
				window.localStorage.setItem( OPEN_GROUPS_KEY, JSON.stringify( this.openGroups ) );
			} catch ( e ) {
				// Ignore storage errors.
			}
		},

		ensureActiveGroupOpen() {
			const active = this.navTabs.find( ( tab ) => this.activeTab( tab ) && this.hasTabSubTabs( tab ) );
			if ( ! active ) {
				return;
			}
			if ( ! this.openGroups[ active.slug ] ) {
				this.openGroups = {
					...this.openGroups,
					[ active.slug ]: true,
				};
				this.saveOpenGroups();
			}
		},

		toggleCollapse() {
			this.isCollapsed = ! this.isCollapsed;
			this.hoveredFlyoutSlug = null;
			this.flyoutStyle = {};
			this.clearHoverCloseTimer();
			try {
				window.localStorage.setItem( STORAGE_KEY, this.isCollapsed ? '1' : '0' );
			} catch ( e ) {
				// Ignore storage errors.
			}
			this.$nextTick( () => {
				this.updateFixedPosition();
			} );
		},

		isFlyoutVisible( tab ) {
			return this.hoveredFlyoutSlug === tab.slug;
		},

		positionFlyout( groupEl ) {
			if ( ! groupEl || typeof groupEl.getBoundingClientRect !== 'function' ) {
				this.flyoutStyle = {};
				return;
			}
			const rect = groupEl.getBoundingClientRect();
			const gap = 8;
			const top = Math.max( 8, Math.round( rect.top ) );
			const left = Math.round( rect.right + gap );
			this.flyoutStyle = {
				top: `${ top }px`,
				left: `${ left }px`,
			};
		},

		onGroupPointerEnter( tab, event ) {
			if ( this.isMobileView || ! this.navCollapsed || ! this.hasTabSubTabs( tab ) ) {
				return;
			}
			this.clearHoverCloseTimer();
			const groupEl = event && event.currentTarget ? event.currentTarget : null;
			this.positionFlyout( groupEl );
			this.hoveredFlyoutSlug = tab.slug;
		},

		onGroupPointerLeave() {
			this.scheduleHoverClose();
		},

		onFlyoutPointerEnter() {
			this.clearHoverCloseTimer();
		},

		scheduleHoverClose() {
			this.clearHoverCloseTimer();
			this.hoverCloseTimer = window.setTimeout( () => {
				this.hoveredFlyoutSlug = null;
				this.flyoutStyle = {};
				this.hoverCloseTimer = null;
			}, 160 );
		},

		clearHoverCloseTimer() {
			if ( this.hoverCloseTimer ) {
				window.clearTimeout( this.hoverCloseTimer );
				this.hoverCloseTimer = null;
			}
		},

		isGroupOpen( tab ) {
			return !! this.openGroups[ tab.slug ];
		},

		toggleGroup( slug ) {
			const next = ! this.openGroups[ slug ];
			this.openGroups = {
				...this.openGroups,
				[ slug ]: next,
			};
			this.saveOpenGroups();
		},

		onSimpleLinkClick( tab, event ) {
			if ( 'customize' === tab.slug ) {
				this.closeMobileMenu();
				return;
			}
			this.closeMobileMenu();
		},

		onMainTabClick( tab, event ) {
			if ( ! this.hasTabSubTabs( tab ) ) {
				return;
			}
			// Parent labels only expand/collapse. Sub-tabs are chosen explicitly (AIOL-846).
			event.preventDefault();
			if ( this.navCollapsed ) {
				return;
			}
			this.toggleGroup( tab.slug );
		},

		hasTabSubTabs( tab ) {
			return tab['sub-tabs'] && Object.keys( tab['sub-tabs'] ).length > 0;
		},

		getTabSubTabs( tab ) {
			if ( ! this.hasTabSubTabs( tab ) ) {
				return [];
			}
			return Object.values( tab['sub-tabs'] );
		},

		getHref( tab ) {
			if ( tab.href ) {
				return tab.href;
			}
			if ( 'customize' === tab.slug ) {
				return this.customizeUrl;
			}
			return window.aio_login__app_object.admin_url + '&tab=' + tab.slug;
		},

		getSubHref( parentTab, subTab ) {
			return `${ window.aio_login__app_object.admin_url }&tab=${ parentTab.slug }#/${ subTab.slug }`;
		},

		getCurrentParentTabSlug() {
			const url = new URL( window.location.href );
			return url.searchParams.get( 'tab' ) || 'dashboard';
		},

		getCurrentHashSlug() {
			const hash = window.location.hash || '';
			return hash.replace( /^#\/?/, '' ).split( '/' )[ 0 ] || '';
		},

		/**
		 * Prefer Vue Router path so sidebar active state updates reactively on sub-tab nav.
		 */
		getActiveSubTabSlug() {
			if ( this.$route && this.$route.path ) {
				const fromRoute = String( this.$route.path ).replace( /^\/+|\/+$/g, '' );
				if ( fromRoute ) {
					return fromRoute;
				}
			}
			return this.getCurrentHashSlug();
		},

		isSubTabActive( parentTab, subTab ) {
			if ( this.getCurrentParentTabSlug() !== parentTab.slug ) {
				return false;
			}
			const activeSlug = this.getActiveSubTabSlug();
			if ( activeSlug ) {
				return activeSlug === subTab.slug;
			}
			const subs = this.getTabSubTabs( parentTab );
			return subs.length > 0 && subs[ 0 ].slug === subTab.slug;
		},

		onSubTabClick( parentTab, subTab, event ) {
			if ( this.getCurrentParentTabSlug() === parentTab.slug && this.$router ) {
				event.preventDefault();
				this.$router.push( '/' + subTab.slug );
				this.closeMobileMenu();
				return;
			}
			this.closeMobileMenu();
		},

		activeTab( tab ) {
			if ( 'customize' === tab.slug || 'getpro' === tab.slug ) {
				return false;
			}
			const url = new URL( window.location.href );
			if ( ! url.searchParams.get( 'tab' ) ) {
				return tab.slug === 'dashboard';
			}
			return url.searchParams.get( 'tab' ) === tab.slug;
		},

		getMainItemClasses( tab ) {
			if ( this.activeTab( tab ) ) {
				this.test_tab = tab;
			}
			return {
				'aio-login-sidebar__item': true,
				'is-active': this.activeTab( tab ),
			};
		},

		/**
		 * Map plugin tab slug → Figma nav icon basename (assets/images/nav/).
		 */
		getNavIconKey( tab ) {
			const map = {
				dashboard: 'dashboard',
				'login-protection': 'login-protection',
				'2fa': '2fa',
				'passwordless-authentication': 'passwordless',
				'activity-log': 'activity-log',
				security: 'security',
				'temp-access': 'temp-access',
				'social-login': 'social-login',
				integrations: 'integrations',
				customize: 'customize',
				license: 'security',
			};
			return map[ tab.slug ] || map[ tab.icon ] || null;
		},

		getSrc( tab ) {
			const key = this.getNavIconKey( tab );
			const active = this.activeTab( tab );

			if ( key ) {
				if ( active ) {
					return this.assetsUrl + 'images/nav/' + key + '-active.svg';
				}
				return this.assetsUrl + 'images/nav/' + key + '.svg';
			}

			return this.assetsUrl + `images/icons/${ tab.icon }${ active ? '-active' : '' }.png`;
		},
	},
};
</script>

<style scoped>
.aio-login-nav-wrap {
	--aio-login-sidebar-width: 280px;
	flex: 0 0 auto;
	width: var(--aio-login-sidebar-width);
	align-self: flex-start;
	box-sizing: border-box;
}

.aio-login-nav-wrap.is-collapsed {
	--aio-login-sidebar-width: 78px;
}

.aio-login-sidebar__spacer {
	width: var(--aio-login-sidebar-width);
	height: 1px;
	pointer-events: none;
	visibility: hidden;
}

.aio-login-sidebar__menu-btn {
	display: none;
}

.aio-login-sidebar__backdrop {
	display: none;
}

.aio-login-sidebar {
	position: relative;
	width: var(--aio-login-sidebar-width);
	background: #ffffff;
	border: 1px solid #ebe8eb;
	border-radius: 10px;
	display: flex;
	flex-direction: column;
	justify-content: flex-start;
	align-items: stretch;
	padding: 10px;
	box-sizing: border-box;
	overflow: hidden;
}

.aio-login-sidebar.is-fixed {
	position: fixed;
	z-index: 100;
	margin: 0;
}

.aio-login-sidebar.is-collapsed {
	overflow: visible;
	z-index: 110;
	align-items: center;
}

.aio-login-sidebar__top {
	display: flex;
	flex-direction: column;
	gap: 15px;
	min-height: 0;
	flex: 1 1 auto;
	width: 100%;
	overflow: hidden;
}

.aio-login-sidebar.is-collapsed .aio-login-sidebar__top {
	align-items: center;
	gap: 10px;
	/* Allow collapsed hover flyouts to escape the column. */
	overflow: visible;
}

.aio-login-sidebar__brand {
	display: flex;
	align-items: center;
	gap: 10px;
	padding-right: 6px;
	min-height: 45px;
	width: 100%;
}

.aio-login-sidebar__brand.is-collapsed {
	justify-content: center;
	padding-right: 0;
}

.aio-login-sidebar__brand-logo {
	width: 45px;
	height: 45px;
	padding: 5px 9px;
	object-fit: contain;
	box-sizing: border-box;
	border-radius: 4.5px;
	flex-shrink: 0;
}

.aio-login-sidebar__brand-text {
	display: flex;
	align-items: center;
	gap: 6px;
	min-width: 0;
	flex: 1 1 auto;
}

.aio-login-sidebar__brand-name {
	font-family: Figtree, sans-serif;
	font-size: 20px;
	font-weight: 600;
	line-height: 1.1;
	color: #000;
	white-space: nowrap;
}

.aio-login-sidebar__toggle {
	flex: 0 0 auto;
	width: 22px;
	height: 22px;
	margin: 0 0 0 auto;
	padding: 0;
	border: none;
	border-radius: 999px;
	background: transparent;
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	justify-content: center;
}

.aio-login-sidebar__toggle--edge {
	position: absolute;
	top: 19px;
	right: -16px;
	width: 31px;
	height: 31px;
	margin: 0;
	background: #fff;
	border: 1px solid #ebe8eb;
	border-left: none;
	border-radius: 0 14px 14px 0;
	box-shadow: none;
	z-index: 5;
}

.aio-login-sidebar__toggle:hover {
	opacity: 0.85;
}

.aio-login-sidebar__toggle-icon {
	display: block;
	width: 22px;
	height: 22px;
	object-fit: contain;
}

/* expand.svg is same left chevron as collapse — flip it for collapsed state. */
.aio-login-sidebar__toggle--edge .aio-login-sidebar__toggle-icon {
	transform: rotate(180deg);
}

.aio-login-sidebar__main {
	display: flex;
	flex-direction: column;
	gap: 10px;
	overflow-y: auto;
	overflow-x: clip;
	scrollbar-width: thin;
	scrollbar-color: #d8b4fe transparent;
	padding-bottom: 8px;
}

.aio-login-sidebar.is-collapsed .aio-login-sidebar__main {
	overflow: visible;
	align-items: center;
	width: 100%;
}

.aio-login-sidebar__group {
	display: flex;
	flex-direction: column;
	gap: 0;
	position: relative;
}

.aio-login-sidebar__header {
	display: flex;
	align-items: stretch;
	gap: 0;
	min-height: 40px;
	border-radius: 6px;
}

.aio-login-sidebar__header .aio-login-sidebar__item {
	flex: 1 1 auto;
	min-width: 0;
}

.aio-login-sidebar__chevron {
	flex: 0 0 auto;
	width: 28px;
	min-width: 28px;
	margin: 0;
	padding: 0;
	border: none;
	border-radius: 0 6px 6px 0;
	background: transparent;
	color: #8d8c8c;
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	justify-content: center;
}

.aio-login-sidebar__chevron-icon {
	display: block;
	width: 10px;
	height: 6px;
	object-fit: contain;
	transition: transform 0.22s ease;
	/* Default SVG points down = collapsed. Expanded flips to up. */
	transform: none;
}

.aio-login-sidebar__chevron.is-open .aio-login-sidebar__chevron-icon {
	transform: scaleY(-1);
}

.aio-login-sidebar__header.is-active .aio-login-sidebar__chevron-icon {
	filter: brightness(0) invert(1);
}

/* Tab states (Figma): Default = light grey, Hover = black, Active = purple + white. */
.aio-login-sidebar__item {
	display: flex;
	align-items: center;
	gap: 10px;
	min-height: 40px;
	padding: 10px;
	border-radius: 6px;
	text-decoration: none;
	background: transparent;
	color: #8d8c8c;
	font-weight: 400;
	font-size: 14px;
	line-height: 18px;
	transition: background 0.15s ease, color 0.15s ease, opacity 0.15s ease;
	box-sizing: border-box;
}

.aio-login-sidebar.is-collapsed .aio-login-sidebar__item {
	justify-content: center;
	padding: 10px;
	width: 40px;
}

.aio-login-sidebar__item:hover {
	background: transparent;
	color: #000000;
}

.aio-login-sidebar__item.is-active {
	background: #6e16df;
	color: #ffffff;
	font-weight: 600;
}

.aio-login-sidebar__item.is-active:hover {
	background: #6e16df;
	color: #ffffff;
}

.aio-login-sidebar__header.is-active .aio-login-sidebar__item,
.aio-login-sidebar__header.is-active .aio-login-sidebar__chevron {
	color: #ffffff;
}

.aio-login-sidebar__header.is-active {
	background: #6e16df;
}

.aio-login-sidebar__header.is-active .aio-login-sidebar__item:hover {
	background: transparent;
	color: #ffffff;
}

.aio-login-sidebar__header:not(.is-active):hover .aio-login-sidebar__item {
	color: #000000;
}

.aio-login-sidebar__header:not(.is-active):hover .aio-login-sidebar__chevron {
	color: #000000;
}

.aio-login-sidebar__header:not(.is-active):hover .aio-login-sidebar__icon {
	opacity: 1;
	filter: none;
}

.aio-login-sidebar__icon-wrap {
	flex-shrink: 0;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 20px;
	height: 20px;
}

.aio-login-sidebar__icon {
	display: block;
	width: 20px;
	height: 20px;
	object-fit: contain;
	transition: opacity 0.15s ease, filter 0.15s ease;
}

/* Black SVG icons → light grey in default; full black on hover; white via -active.svg. */
.aio-login-sidebar__item:not(.is-active) .aio-login-sidebar__icon {
	opacity: 0.55;
	filter: brightness(0);
}

.aio-login-sidebar__item:not(.is-active):hover .aio-login-sidebar__icon {
	opacity: 1;
	filter: brightness(0);
}

.aio-login-sidebar__item.is-active .aio-login-sidebar__icon {
	opacity: 1;
	filter: none;
}

.aio-login-sidebar__label {
	flex: 1 1 auto;
	min-width: 0;
	line-height: 18px;
}

.aio-login-sidebar__dropdown {
	padding: 0;
}

.aio-login-sidebar__dropdown-panel {
	display: flex;
	flex-direction: column;
	gap: 0;
	padding-top: 4px;
}

.aio-login-sidebar__child-item {
	display: flex;
	align-items: center;
	min-height: 40px;
	padding: 10px 10px 10px 40px;
	border-radius: 6px;
	text-decoration: none;
	color: #8d8c8c;
	font-size: 14px;
	font-weight: 400;
	line-height: 18px;
	box-sizing: border-box;
}

.aio-login-sidebar__child-item:hover {
	background: transparent;
	color: #000000;
}

.aio-login-sidebar__child-item.is-active {
	color: #6e16df;
	font-weight: 600;
	background: #f3e8ff;
}

.aio-login-sidebar__flyout {
	position: fixed;
	z-index: 100050;
	min-width: 220px;
	padding: 10px;
	background: #fff;
	border: 1px solid #ebe8eb;
	border-radius: 10px;
	box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
	/* top/left set inline from getBoundingClientRect so overflow ancestors cannot clip. */
}

.aio-login-sidebar__flyout-heading {
	margin: 0 0 6px;
	padding: 4px 8px;
	font-size: 12px;
	font-weight: 700;
	color: #6e16df;
}

.aio-login-sidebar__flyout-panel .aio-login-sidebar__child-item {
	padding-left: 10px;
}

.aio-login-sidebar__footer {
	display: flex;
	flex-direction: column;
	gap: 10px;
	padding-top: 8px;
	margin-top: auto;
	flex-shrink: 0;
	width: 100%;
}

.aio-login-sidebar__footer-link {
	display: flex;
	align-items: center;
	gap: 11px;
	min-height: 45px;
	padding: 11px;
	border-radius: 7px;
	text-decoration: none;
	color: #000;
	font-size: 14px;
	font-weight: 400;
	line-height: 1.3;
	box-sizing: border-box;
}

.aio-login-sidebar__footer-link:hover {
	background: #f5f5f5;
}

.aio-login-sidebar__footer-icon {
	display: block;
	width: 23px;
	height: 23px;
	object-fit: contain;
	flex-shrink: 0;
}

.aio-login-sidebar__upgrade {
	display: flex;
	align-items: center;
	gap: 11px;
	min-height: 45px;
	padding: 11px;
	border-radius: 7px;
	text-decoration: none;
	background: #fbbc09;
	color: #000;
	font-size: 16px;
	font-weight: 600;
	line-height: 1.3;
	box-sizing: border-box;
}

.aio-login-sidebar__upgrade:hover {
	filter: brightness(0.97);
	color: #000;
}

.aio-login-sidebar__upgrade-label {
	flex: 1 1 auto;
	min-width: 0;
}

.aio-login-sidebar__upgrade-arrow {
	display: block;
	width: 9px;
	height: 15px;
	object-fit: contain;
	margin-left: auto;
	flex-shrink: 0;
}

.aio-login-sidebar__footer-link.is-icon-only,
.aio-login-sidebar__upgrade.is-icon-only {
	justify-content: center;
	padding: 11px;
	width: auto;
}

.aio-login-sidebar.is-collapsed .aio-login-sidebar__footer {
	align-items: center;
	width: 100%;
}

.aio-sidebar-dropdown-enter-active,
.aio-sidebar-dropdown-leave-active {
	transition: opacity 0.18s ease, transform 0.18s ease;
}

.aio-sidebar-dropdown-enter-from,
.aio-sidebar-dropdown-leave-to {
	opacity: 0;
	transform: translateY(-4px);
}

.aio-sidebar-flyout-enter-active,
.aio-sidebar-flyout-leave-active {
	transition: opacity 0.15s ease, transform 0.15s ease;
}

.aio-sidebar-flyout-enter-from,
.aio-sidebar-flyout-leave-to {
	opacity: 0;
	transform: translateX(-4px);
}

@media screen and (max-width: 782px) {
	.aio-login-nav-wrap,
	.aio-login-nav-wrap.is-collapsed {
		width: 100%;
		--aio-login-sidebar-width: 100%;
	}

	.aio-login-sidebar__spacer {
		display: none;
	}

	.aio-login-sidebar__menu-btn {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		margin: 0 0 12px;
		padding: 8px 12px;
		border: 1px solid #ebe8eb;
		border-radius: 6px;
		background: #fff;
		color: #6e16df;
		cursor: pointer;
		font-size: 14px;
		font-weight: 600;
	}

	.aio-login-sidebar__menu-btn .dashicons {
		width: 18px;
		height: 18px;
		font-size: 18px;
		line-height: 1;
	}

	.aio-login-sidebar__backdrop {
		display: block;
		position: fixed;
		left: 0;
		right: 0;
		bottom: 0;
		z-index: 100000;
		background: rgba(15, 23, 42, 0.35);
	}

	.aio-login-sidebar.is-mobile {
		display: none;
		position: fixed;
		top: var(--aio-login-mobile-menu-top, 46px);
		left: 12px;
		right: 12px;
		bottom: 12px;
		height: auto;
		min-height: 0;
		max-height: none;
		z-index: 100001;
		width: auto;
		overflow: hidden;
	}

	.aio-login-sidebar.is-mobile.is-mobile-open {
		display: flex;
	}

	.aio-login-sidebar.is-mobile .aio-login-sidebar__brand {
		flex-shrink: 0;
	}

	.aio-login-sidebar__toggle--close {
		margin-left: auto;
		flex-shrink: 0;
		width: 40px;
		min-width: 40px;
		height: 40px;
		color: #b0b0b0;
	}

	.aio-login-sidebar__close-icon {
		display: block;
		width: 28px;
		height: 28px;
		color: inherit;
	}

	.aio-login-sidebar__toggle--close:hover {
		color: #8d8c8c;
	}
}
</style>
