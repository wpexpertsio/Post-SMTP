import { useState, useEffect } from '@wordpress/element';
import { useNavigate, Link, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import apiFetch from '../../../api/client';
import { getAdminUrls } from '../../../config/admin';
import useConnectionMutations from '../hooks/useConnectionMutations';
import MailerGrid from '../components/MailerGrid';
import ConfigureMailerForm from '../components/ConfigureMailerForm';
import { buildGmailOAuthSaveRow } from '../components/GmailConfigurePanel';
import { buildOffice365OAuthSaveRow } from '../components/Office365ConfigurePanel';
import FormNotice from '../components/FormNotice';
import useMailerCatalog from '../hooks/useMailerCatalog';
import ConnectionsChooseSidebar from '../components/ConnectionsChooseSidebar';
import iconChevronBack from '../../../assets/dashboard/connections/icon-chevron-back.svg';
import { normalizeConnectionSaveRow } from '../model/normalizeConnectionSaveRow';

const urls = getAdminUrls();

const AddConnectionView = () => {
	const navigate = useNavigate();
	const [ searchParams ] = useSearchParams();
	const [ selectedProvider, setSelectedProvider ] = useState( null );
	const [ formValues, setFormValues ] = useState( {} );
	const [ notice, setNotice ] = useState( null );

	const catalogQuery = useMailerCatalog();
	const { create } = useConnectionMutations();

	const providersQuery = useQuery( {
		queryKey: [ 'providers' ],
		queryFn: () => apiFetch( 'providers' ),
		enabled: Boolean( selectedProvider ),
	} );

	const items = catalogQuery.data?.items || [];
	const schema = selectedProvider ? providersQuery.data?.[ selectedProvider ] : null;
	const guideUrl = urls.docs || 'https://postmansmtp.com/documentation/';

	useEffect( () => {
		const preset = searchParams.get( 'provider' );
		if ( preset ) {
			setSelectedProvider( preset );
		}
	}, [ searchParams ] );

	useEffect( () => {
		if ( selectedProvider ) {
			setFormValues( { provider: selectedProvider } );
		}
	}, [ selectedProvider ] );

	const handleSave = async () => {
		setNotice( null );
		try {
			let payload = { ...formValues, provider: selectedProvider };
			if ( selectedProvider === 'gmail_api' ) {
				payload = buildGmailOAuthSaveRow( payload, selectedProvider );
			} else if ( selectedProvider === 'office365_api' ) {
				payload = buildOffice365OAuthSaveRow( payload, selectedProvider );
			}
			payload = normalizeConnectionSaveRow( payload );
			const result = await create.mutateAsync( payload );
			setNotice( { type: 'success', message: result?.message || 'Connection saved.' } );
			const newId = typeof result?.id === 'number' ? result.id : parseInt( result?.id, 10 );
			const dest =
				! Number.isNaN( newId ) && newId >= 0
					? `/connections/${ newId }/edit`
					: '/connections';
			setTimeout( () => navigate( dest ), 600 );
		} catch ( err ) {
			setNotice( { type: 'error', message: err?.message || 'Could not save connection.' } );
		}
	};

	return (
		<div className="ps-v2-conn-page" data-figma-node="672:5745">
			<FormNotice type={ notice?.type } message={ notice?.message } onDismiss={ () => setNotice( null ) } />

			<div
				className="ps-v2-conn-layout ps-v2-conn-layout--aligned-sidebar"
				data-figma-node="1310:16808"
			>
				<section className="ps-v2-conn-panel ps-v2-conn-panel--choose" data-figma-node="672:5748">
					<header className="ps-v2-conn-choose__head">
						<div className="ps-v2-conn-choose__intro">
							<h2 className="ps-v2-conn-panel__title">Choose a mailer</h2>
							<p className="ps-v2-conn-choose__guide">
								Not sure which one?{' '}
								<a href={ guideUrl } target="_blank" rel="noreferrer">
									Read the mailer guide
								</a>
							</p>
						</div>
						<Link to="/connections" className="ps-v2-conn-choose__back">
							<img src={ iconChevronBack } alt="" width="6" height="10" />
							Back to Connections
						</Link>
					</header>

					<MailerGrid
						items={ items }
						selectedSlug={ selectedProvider }
						onSelect={ setSelectedProvider }
					/>
				</section>

				<div
					className="ps-v2-conn-choose__aside ps-v2-conn-choose__aside--upper"
					data-figma-node="672:5901"
				>
					<ConnectionsChooseSidebar
						selectedProvider={ selectedProvider }
						part="upper"
						showActiveMailers={ false }
					/>
				</div>

				{ selectedProvider && schema && (
					<section className="ps-v2-conn-panel ps-v2-conn-panel--configure">
						<div className="ps-v2-conn-choose__configure ps-v2-conn-choose__configure--figma">
							<ConfigureMailerForm
								schema={ schema }
								values={ formValues }
								onChange={ setFormValues }
								provider={ selectedProvider }
								onGrantError={ ( message ) =>
									setNotice( { type: 'error', message } )
								}
							/>
							<div className="ps-v2-conn-form-actions">
								<Link to="/connections" className="ps-v2-btn ps-v2-btn--ghost">Cancel</Link>
								<button
									type="button"
									className="ps-v2-btn ps-v2-btn--primary"
									disabled={ create.isPending }
									onClick={ handleSave }
								>
									{ create.isPending ? 'Saving…' : 'Save Changes' }
								</button>
							</div>
						</div>
					</section>
				) }

				{ selectedProvider && schema && (
					<div className="ps-v2-conn-choose__aside ps-v2-conn-choose__aside--lower">
						<ConnectionsChooseSidebar
							selectedProvider={ selectedProvider }
							part="lower"
						/>
					</div>
				) }
			</div>
		</div>
	);
};

export default AddConnectionView;
