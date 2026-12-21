import iconCheck from '../../../assets/mobile-app/icon-check.svg';
import sidebarDownloadQr from '../../../assets/mobile-app/sidebar-download-qr.png';
import sidebarIllustration from '../../../assets/mobile-app/sidebar-scan-illustration.png';

const SIDEBAR_FEATURES = [
	'Instant Email Failure Alerts',
	'Resend Failed Emails in One Tap',
	'View Email Logs & Error Details',
	'Manage Multiple WordPress Sites',
];

/**
 * Figma 1624:20421 — Mobile App screen sidebar.
 * Download QR (2351:17618) is static — not the plugin connect QR and never hidden when connected.
 */
const MobileAppSidebar = ( { features = SIDEBAR_FEATURES } ) => {
	const list = features?.length ? features : SIDEBAR_FEATURES;

	return (
		<div className="ps-v2-mobile-card ps-v2-mobile-sidebar" data-figma-node="1624:20421">
			<h2 className="ps-v2-mobile-sidebar__heading">Scan &amp; Download Now!</h2>

			<div className="ps-v2-mobile-sidebar__scan" data-figma-node="1624:20423">
				<div
					className="ps-v2-mobile-sidebar__qr"
					data-figma-node="2351:17618"
				>
					<img
						src={ sidebarDownloadQr }
						alt="QR code to download the Post SMTP mobile app"
						width="113"
						height="113"
					/>
				</div>
				<div className="ps-v2-mobile-sidebar__illustration-wrap" data-figma-node="1624:20424" aria-hidden="true">
					<img
						className="ps-v2-mobile-sidebar__illustration"
						src={ sidebarIllustration }
						alt=""
						width="141"
						height="119"
					/>
				</div>
			</div>

			<div className="ps-v2-mobile-sidebar__body" data-figma-node="1624:20544">
				<h3 className="ps-v2-mobile-sidebar__title">Manage Your WordPress Emails on the Go</h3>
				<ul className="ps-v2-mobile-sidebar__features">
					{ list.map( ( item ) => (
						<li key={ item }>
							<img src={ iconCheck } alt="" width="15" height="15" aria-hidden="true" />
							<span>{ item }</span>
						</li>
					) ) }
				</ul>
			</div>
		</div>
	);
};

export default MobileAppSidebar;