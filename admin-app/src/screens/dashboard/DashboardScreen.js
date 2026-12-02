import { useState } from '@wordpress/element';
import { getAdminConfig } from '../../config/admin';
import { useDashboardData } from '../../hooks/useDashboardData';
import ActiveMailersSidebar from './components/v2/ActiveMailersSidebar';
import DomainAuthSidebar from './components/v2/DomainAuthSidebar';
import GmailPromoBar from './components/v2/GmailPromoBar';
import OverviewSection from './components/v2/OverviewSection';
import DashboardReportsTrackingSlot from './components/DashboardReportsTrackingSlot';
import ProUpgradeBanner from './components/v2/ProUpgradeBanner';
import RecentEmailsTable from './components/v2/RecentEmailsTable';
import SetupWizardBanner from './components/v2/SetupWizardBanner';

const hasPrimaryConnection = ( list ) =>
	Array.isArray( list ) &&
	list.some(
		( c ) =>
			c &&
			c.id === 0 &&
			String( c.provider || c.transport_type || '' ).trim() !== ''
	);

/**
 * Figma: Post-SMTP-Dashboard-Revamp — node 672-4922 (Main)
 */
const DashboardScreen = () => {
	const config = getAdminConfig();
	const [ period, setPeriod ] = useState( 'week' );
	const { stats, logs, connections, queries } = useDashboardData( period );

	const connectionsSettled =
		queries.connections.isSuccess || queries.connections.isError;
	const showWizardBanner = connectionsSettled
		? ! hasPrimaryConnection( connections )
		: ! Boolean( config.hasPrimaryConnection ) &&
			config.showSetupWizardPrompt !== false;

	return (
		<div className="ps-dashboard-v2">
			{ showWizardBanner && <SetupWizardBanner /> }

			<div
				className="ps-dashboard-v2__row ps-dashboard-v2__row--metrics"
				data-figma-node="672:4935"
			>
				<OverviewSection
					period={ period }
					onPeriodChange={ setPeriod }
					stats={ stats }
					statsQuery={ queries.stats }
					isPro={ Boolean( config.isPro ) }
				/>
				<DomainAuthSidebar />
			</div>

			<div className="ps-dashboard-v2__grid" data-figma-node="672:4987">
				<div className="ps-dashboard-v2__main">
					<GmailPromoBar />
					<RecentEmailsTable logs={ logs } logsQuery={ queries.logs } />
					<DashboardReportsTrackingSlot />
					{ ! config.isPro && <ProUpgradeBanner /> }
				</div>

				<aside className="ps-dashboard-v2__sidebar">
					<ActiveMailersSidebar connections={ connections } connectionsQuery={ queries.connections } />
				</aside>
			</div>
		</div>
	);
};

export default DashboardScreen;
