import { useState } from 'react';
import { iconChevron } from '../emailLogAssets';

const EmailLogAccordion = ( { title, defaultOpen = false, figmaNode, children } ) => {
	const [ open, setOpen ] = useState( defaultOpen );

	return (
		<section
			className={ `ps-el-drawer-section${ open ? ' is-open' : '' }` }
			data-figma-node={ figmaNode }
		>
			<button
				type="button"
				className="ps-el-drawer-section__trigger"
				onClick={ () => setOpen( ! open ) }
				aria-expanded={ open }
			>
				<span className="ps-el-drawer-section__title">{ title }</span>
				<img
					className="ps-el-drawer-section__chevron"
					src={ iconChevron }
					alt=""
					width="10"
					height="6"
					aria-hidden="true"
				/>
			</button>
			{ open && <div className="ps-el-drawer-section__panel">{ children }</div> }
		</section>
	);
};

export default EmailLogAccordion;