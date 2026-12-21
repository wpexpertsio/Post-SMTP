import { MAILER_CONNECTION_ICONS, normalizeMailerSlug } from '../../connections/model/mailerConnectionIcons';
import smtpIcon from '../../../assets/dashboard/connections/mailers/other_smtp.svg';

const EmailLogMailerCell = ( { mailer, mailerLabel, route, routeLabel } ) => {
	const slug = normalizeMailerSlug( mailer ) || 'smtp';
	const icon = MAILER_CONNECTION_ICONS[ slug ] || smtpIcon;
	const isFallback = route === 'fallback';
	const routeName = routeLabel || ( isFallback ? 'Fallback' : 'Primary' );
	const mailerName = mailerLabel || mailer || 'Mailer';
	const routeBadgeText = isFallback ? 'FALLBACK' : 'PRIMARY';
	const figmaNode = isFallback ? '2294:22074' : '2294:22031';

	return (
		<div className="ps-el-mailer" data-figma-node={ figmaNode }>
			<span className="ps-el-mailer__icon-wrap" aria-hidden="true">
				<img className="ps-el-mailer__icon" src={ icon } alt="" width="16" height="16" />
			</span>
			<span
				className={
					isFallback
						? 'ps-el-mailer__route-wrap ps-el-mailer__route-wrap--fallback'
						: 'ps-el-mailer__route-wrap ps-el-mailer__route-wrap--primary'
				}
				tabIndex={ 0 }
				aria-label={ `${ routeName } — ${ mailerName }` }
			>
				<span
					className={ `ps-el-mailer__route${ isFallback ? ' ps-el-mailer__route--fallback' : ' ps-el-mailer__route--primary' }` }
				>
					{ isFallback ? 'F' : 'P' }
				</span>
				<span className="ps-el-mailer__route-tip" role="tooltip">
					<span className="ps-el-mailer__route-tip-name">{ mailerName }</span>
					<span
						className={
							isFallback
								? 'ps-el-mailer__route-tip-badge ps-el-mailer__route-tip-badge--fallback'
								: 'ps-el-mailer__route-tip-badge ps-el-mailer__route-tip-badge--primary'
						}
					>
						{ routeBadgeText }
					</span>
				</span>
			</span>
		</div>
	);
};

export default EmailLogMailerCell;