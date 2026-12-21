import { iconRecipientAt } from '../emailLogAssets';

const RecipientRow = ( { label, emails } ) => {
	const list = emails?.length ? emails : [];
	if ( ! list.length ) {
		return null;
	}

	return (
		<div className="ps-el-drawer__recipient-row">
			<span className="ps-el-drawer__recipient-label">{ label }</span>
			<div className="ps-el-drawer__chips">
				{ list.map( ( email ) => (
					<span key={ email } className="ps-el-drawer__chip">
						<img src={ iconRecipientAt } alt="" width="12" height="12" aria-hidden="true" />
						<span>{ email }</span>
					</span>
				) ) }
			</div>
		</div>
	);
};

const EmailLogDrawerRecipients = ( { to, cc, bcc } ) => (
	<>
		<RecipientRow label="To:" emails={ to } />
		<RecipientRow label="CC:" emails={ cc } />
		<RecipientRow label="BCC:" emails={ bcc } />
	</>
);

export default EmailLogDrawerRecipients;