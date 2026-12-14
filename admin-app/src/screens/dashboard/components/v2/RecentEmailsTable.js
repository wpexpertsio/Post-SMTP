import { Link } from 'react-router-dom';
import { DASHBOARD_RECENT_LOGS_LIMIT } from '../../../../api/dashboard';
import QueryState from '../../../../components/ui/QueryState';
import { formatEmailLogDate } from '../../../../utils/format';
import RecentEmailRecipientsCell from './RecentEmailRecipientsCell';
import { recentEmailsEmpty, statusCheck, statusFail, statusQueued } from './recentEmailsAssets';

const STATUS = {
	success: {
		className: 'is-success',
		label: 'Success',
		icon: statusCheck,
	},
	in_queue: {
		className: 'is-queued',
		label: 'Queued',
		icon: statusQueued,
	},
	failed: {
		className: 'is-failed',
		label: 'Failed',
		icon: statusFail,
	},
};

const resolveStatus = ( status ) => {
	if ( status === 'success' || status === 'in_queue' ) {
		return STATUS[ status ];
	}
	return STATUS.failed;
};

const StatusBadge = ( { status } ) => {
	const config = resolveStatus( status );
	return (
		<span className={ `ps-v2-status ${ config.className }` }>
			<img src={ config.icon } alt="" width="12" height="12" />
			{ config.label }
		</span>
	);
};

const RECENT_LIMIT = DASHBOARD_RECENT_LOGS_LIMIT;

const RecentEmailsEmpty = () => (
	<div className="ps-v2-recent-empty" data-figma-node="1055:26704">
		<div className="ps-v2-recent-empty__inner" data-figma-node="1055:38281">
			<img
				className="ps-v2-recent-empty__icon"
				src={ recentEmailsEmpty }
				alt=""
				width="23"
				height="18"
				aria-hidden="true"
			/>
			<p className="ps-v2-recent-empty__text">Your first email will show up here.</p>
		</div>
	</div>
);

/**
 * Figma: Post-SMTP-Dashboard-Revamp — node 672-5018 (table), 1055-26696 (empty)
 */
const RecentEmailsTable = ( { logs, logsQuery } ) => {
	const recent = logs.slice( 0, RECENT_LIMIT );
	const showEmpty =
		! logsQuery.isLoading && ! logsQuery.isError && recent.length === 0;

	return (
		<section
			className="ps-v2-panel ps-v2-panel--recent"
			data-figma-node={ showEmpty ? '1055:26696' : '672:5018' }
		>
			<div className="ps-v2-panel__head">
				<div className="ps-v2-panel__title-group">
					<h2>Recent Emails</h2>
					{ ! showEmpty && recent.length > 0 && (
						<span className="ps-v2-recent-pill">
							{ `Last ${ recent.length } emails` }
						</span>
					) }
				</div>
				{ ! showEmpty && (
					<Link to="/email-logs" className="ps-v2-recent-view-all">
						View All
					</Link>
				) }
			</div>
			<QueryState isLoading={ logsQuery.isLoading } isError={ logsQuery.isError } error={ logsQuery.error }>
				{ showEmpty ? (
					<RecentEmailsEmpty />
				) : (
					<div className="ps-v2-recent-table-wrap">
						<table className="ps-v2-recent-table">
							<colgroup>
								<col className="ps-v2-recent-table__col-subject" />
								<col className="ps-v2-recent-table__col-email" />
								<col className="ps-v2-recent-table__col-status" />
								<col className="ps-v2-recent-table__col-date" />
							</colgroup>
							<thead>
								<tr>
									<th>Subject</th>
									<th>Email to</th>
									<th>Status</th>
									<th>Date</th>
								</tr>
							</thead>
							<tbody>
								{ recent.map( ( log ) => (
									<tr key={ log.id }>
										<td className="ps-v2-recent-table__subject">{ log.subject || '(No subject)' }</td>
										<td className="ps-v2-recent-table__email">
											<RecentEmailRecipientsCell log={ log } />
										</td>
										<td>
											<StatusBadge status={ log.status } />
										</td>
										<td className="ps-v2-recent-table__date">{ formatEmailLogDate( log.delivery_time ) }</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</div>
				) }
			</QueryState>
		</section>
	);
};

export default RecentEmailsTable;