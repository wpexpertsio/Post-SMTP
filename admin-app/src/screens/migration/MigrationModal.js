import { useEffect, useState } from '@wordpress/element';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import apiFetch from '../../api/client';
import badgeStar from '../../assets/migration/badge-star.svg';
import successCheck from '../../assets/migration/success-check.svg';
import dashboardArrow from '../../assets/migration/dashboard-arrow.svg';

const config = window.postSmtpAdmin || {};
const dashboardUrl = config.adminUrls?.dashboard || '/wp-admin/admin.php?page=postman';
const pluginsUrl = config.adminUrls?.plugins || '/wp-admin/plugins.php';
const connectionsUrl = `${ dashboardUrl }#/connections`;
const REQUIRED_PRO_VERSION = '2.0.0';

const MIGRATE_PREVIEW_ITEMS = [
	'Primary Connection',
	'Email Logs',
	'Reports & Analytic',
	'Settings & Notifications',
];

const LOADING_STEPS = [
	'Checking your existing Settings.',
	'Checking Post SMTP Free and Post SMTP Pro versions.',
	'Moving your Primary Connection.',
	'Moving Email Logs entries.',
	'Moving your Settings and Notifications.',
	'Opening the New Post SMTP Experience.',
];

/** All steps turn green one-by-one over ~4.5s (Figma loading state). */
const PROGRESS_TOTAL_MS = 4500;
const PROGRESS_STEP_MS = PROGRESS_TOTAL_MS / LOADING_STEPS.length;

const Badge = () => (
	<div className="ps-migration-modal__badge">
		<img className="ps-migration-modal__badge-icon" src={ badgeStar } alt="" width="14" height="14" />
		<span className="ps-migration-modal__badge-label">Post SMTP Update</span>
	</div>
);

const GreenCheckIcon = () => (
	<svg className="ps-migration-modal__progress-check" viewBox="0 0 14 14" aria-hidden="true">
		<circle cx="7" cy="7" r="7" fill="#059669" />
		<path
			fill="#fff"
			d="M6.2 9.1 3.9 6.8l.65-.65 1.65 1.65 3.2-3.2.65.65-3.85 3.85z"
		/>
	</svg>
);

const BlueSyncIcon = () => (
	<svg className="ps-migration-modal__progress-sync" viewBox="0 0 14 14" aria-hidden="true">
		<circle cx="7" cy="7" r="7" fill="#5279cc" />
		<path
			fill="#fff"
			d="M7 2.75a4.25 4.25 0 0 1 4.05 2.95H9.5l1.55 1.78-1.55 1.77V7.55A3.05 3.05 0 1 0 10.1 7H11.4A4.75 4.75 0 1 1 7 11.75 4.75 4.75 0 0 1 2.25 7 4.75 4.75 0 0 1 7 2.75z"
		/>
	</svg>
);

const PendingDot = () => (
	<span className="ps-migration-modal__progress-pending" aria-hidden="true" />
);

const MigrationModal = () => {
	const [ step, setStep ] = useState( 'preview' );
	const [ completedStepCount, setCompletedStepCount ] = useState( 0 );
	const [ migrationApiDone, setMigrationApiDone ] = useState( false );
	const [ consentAccepted, setConsentAccepted ] = useState( false );
	const queryClient = useQueryClient();

	const previewQuery = useQuery( {
		queryKey: [ 'migration-preview' ],
		queryFn: () => apiFetch( 'migration/preview' ),
		refetchOnWindowFocus: true,
	} );

	useEffect( () => {
		const onVisibility = () => {
			if ( document.visibilityState === 'visible' ) {
				previewQuery.refetch();
			}
		};
		document.addEventListener( 'visibilitychange', onVisibility );
		return () => document.removeEventListener( 'visibilitychange', onVisibility );
	}, [ previewQuery ] );

	const migrateMutation = useMutation( {
		mutationFn: () => apiFetch( 'migration/start', { method: 'POST' } ),
		onSuccess: () => {
			setMigrationApiDone( true );
			queryClient.invalidateQueries( { queryKey: [ 'connections' ] } );
		},
		onError: () => {
			setStep( 'preview' );
			setMigrationApiDone( false );
			setCompletedStepCount( 0 );
		},
	} );

	useEffect( () => {
		if ( step !== 'migrating' ) {
			return undefined;
		}

		setCompletedStepCount( 0 );
		setMigrationApiDone( false );

		const timers = LOADING_STEPS.map( ( _, index ) =>
			window.setTimeout( () => {
				setCompletedStepCount( index + 1 );
			}, ( index + 1 ) * PROGRESS_STEP_MS )
		);

		return () => {
			timers.forEach( ( id ) => window.clearTimeout( id ) );
		};
	}, [ step ] );

	useEffect( () => {
		if (
			step !== 'migrating' ||
			! migrationApiDone ||
			completedStepCount < LOADING_STEPS.length
		) {
			return undefined;
		}

		const doneTimer = window.setTimeout( () => {
			setStep( 'done' );
		}, 400 );

		return () => window.clearTimeout( doneTimer );
	}, [ step, migrationApiDone, completedStepCount ] );

	const preview = previewQuery.data || {};
	const alreadyMigrated = Boolean( preview.already_migrated );
	const proGate = preview.pro_gate || config.migrationPro?.pro_gate || 'none';
	const proBlocked = proGate === 'upgrade_required';
	const requiredPro =
		preview.pro_required_version || config.migrationPro?.pro_required_version || REQUIRED_PRO_VERSION;
	const detectedPro =
		preview.pro_detected_version || config.migrationPro?.pro_detected_version || null;
	const canMigrate =
		! proBlocked && preview.can_migrate !== false && ! alreadyMigrated;

	const startMigration = () => {
		setStep( 'migrating' );
		migrateMutation.mutate();
	};

	const modalShell = ( content, figmaNode ) => (
		<div
			className="ps-migration-modal ps-migration-modal--animate"
			data-figma-node={ figmaNode }
			role="dialog"
			aria-modal="true"
			aria-labelledby="ps-migration-modal-title"
		>
			<div className="ps-migration-modal__inner">{ content }</div>
		</div>
	);

	if ( previewQuery.isLoading ) {
		return modalShell(
			<>
				<Badge />
				<p className="ps-migration-modal__body">Loading migration preview…</p>
			</>,
			'952:15291'
		);
	}

	if ( proBlocked ) {
		return modalShell(
			<>
				<div className="ps-migration-modal__header">
					<Badge />
					<h2 id="ps-migration-modal-title" className="ps-migration-modal__title">
						Update Post SMTP Pro first
					</h2>
					<p className="ps-migration-modal__body">
						Core 5.0 migration needs Post SMTP Pro { requiredPro } or newer. Remove an older Pro
						package or upgrade it, then return here to migrate.
					</p>
				</div>
				{ preview.pro_error && (
					<p className="ps-migration-modal__error">{ preview.pro_error }</p>
				) }
				<div className="ps-migration-modal__pro-gate-meta">
					<p>
						<strong>Detected:</strong>{ ' ' }
						{ detectedPro || 'unknown' }
					</p>
					<p>
						<strong>Required:</strong> { requiredPro } or higher
					</p>
				</div>
				<ul className="ps-migration-modal__pro-gate-steps">
					<li>Deactivate and delete Post SMTP Pro 1.5.x from Plugins, or install Pro { requiredPro }.</li>
					<li>Refresh this page after updating plugins.</li>
				</ul>
				<div className="ps-migration-modal__actions ps-migration-modal__actions--end">
					<a href={ dashboardUrl } className="ps-migration-modal__btn-outline">
						Back
					</a>
					<a href={ pluginsUrl } className="ps-migration-modal__btn-primary">
						Manage plugins
					</a>
				</div>
			</>,
			'pro-gate'
		);
	}

	if ( step === 'done' || alreadyMigrated ) {
		return modalShell(
			<>
				<div className="ps-migration-modal__success-header">
					<div className="ps-migration-modal__success-row">
						<img
							className="ps-migration-modal__success-icon"
							src={ successCheck }
							alt=""
							width="60"
							height="60"
						/>
						<div className="ps-migration-modal__success-copy">
							<h2 id="ps-migration-modal-title" className="ps-migration-modal__title">
								You&apos;re all set!
							</h2>
							<p className="ps-migration-modal__body">
								Your Post SMTP settings have been successfully migrated. Welcome to the new Post SMTP
								experience!
							</p>
						</div>
					</div>
				</div>
				<div className="ps-migration-modal__actions ps-migration-modal__actions--end">
					<a href={ connectionsUrl } className="ps-migration-modal__btn-outline">
						View Connections
					</a>
					<a href={ dashboardUrl } className="ps-migration-modal__btn-primary">
						Go to Dashboard
						<img
							className="ps-migration-modal__btn-primary-arrow"
							src={ dashboardArrow }
							alt=""
							width="16"
							height="12"
						/>
					</a>
				</div>
			</>,
			'985:15598'
		);
	}

	if ( step === 'migrating' ) {
		return modalShell(
			<>
				<div className="ps-migration-modal__header">
					<Badge />
					<h2 id="ps-migration-modal-title" className="ps-migration-modal__title">
						Moving your Post SMTP settings
					</h2>
					<p className="ps-migration-modal__body">
						We&apos;re transferring your existing settings to the new experience. This may take a
						moment
					</p>
				</div>
				<ul className="ps-migration-modal__progress" aria-live="polite">
					{ LOADING_STEPS.map( ( label, index ) => {
						const isDone = index < completedStepCount;
						const isActive =
							! isDone &&
							index === completedStepCount &&
							completedStepCount < LOADING_STEPS.length;
						const state = isDone ? 'done' : isActive ? 'active' : 'pending';

						return (
							<li
								key={ label }
								className={ `ps-migration-modal__progress-item is-${ state }` }
							>
								{ isDone && <GreenCheckIcon /> }
								{ isActive && <BlueSyncIcon /> }
								{ ! isDone && ! isActive && <PendingDot /> }
								<span>{ label }</span>
							</li>
						);
					} ) }
				</ul>
				{ migrateMutation.error && (
					<p className="ps-migration-modal__error">{ migrateMutation.error.message }</p>
				) }
				<p className="ps-migration-modal__note">
					Please keep this window open while migration is in progress.
				</p>
			</>,
			'1523:18642'
		);
	}

	return modalShell(
		<>
			<div className="ps-migration-modal__header">
				<Badge />
				<h2 id="ps-migration-modal-title" className="ps-migration-modal__title">
					Ready to Move to the New Experience?
				</h2>
				<p className="ps-migration-modal__body">
					Your existing Post SMTP configuration will be migrated to the updated dashboard. You won&apos;t
					need to setup your connections again.
				</p>
			</div>
			{ preview.pro_error && <p className="ps-migration-modal__error">{ preview.pro_error }</p> }
			<div className="ps-migration-modal__migrate-section">
				<p className="ps-migration-modal__section-title">Here&apos;s what we will migrate:</p>
				<div className="ps-migration-modal__check-grid">
					{ MIGRATE_PREVIEW_ITEMS.map( ( label ) => (
						<div key={ label } className="ps-migration-modal__check-item">
							<GreenCheckIcon />
							{ label }
						</div>
					) ) }
				</div>
			</div>
			<label className="ps-migration-modal__consent">
				<input
					type="checkbox"
					checked={ consentAccepted }
					onChange={ ( event ) => setConsentAccepted( event.target.checked ) }
				/>
				<span>
					I understand that my existing Post SMTP data will be migrated to new experience.
				</span>
			</label>
			<div className="ps-migration-modal__actions ps-migration-modal__actions--end">
				<a href={ dashboardUrl } className="ps-migration-modal__btn-outline">
					Cancel
				</a>
				<button
					type="button"
					className="ps-migration-modal__btn-primary"
					disabled={ ! canMigrate || ! consentAccepted }
					onClick={ startMigration }
				>
					Migrate Now
				</button>
			</div>
		</>,
		'952:15291'
	);
};

export default MigrationModal;
