import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiFetch from '../../../api/client';

const useRevertLegacy = () => {
	const queryClient = useQueryClient();

	const bootstrapQuery = useQuery( {
		queryKey: [ 'tools-revert-legacy' ],
		queryFn: () => apiFetch( 'tools/revert-legacy' ),
	} );

	const acknowledgeMutation = useMutation( {
		mutationFn: () =>
			apiFetch( 'tools/revert-legacy/acknowledge', {
				method: 'POST',
			} ),
		onSuccess: () => {
			queryClient.invalidateQueries( { queryKey: [ 'tools-revert-legacy' ] } );
		},
	} );

	const revertMutation = useMutation( {
		mutationFn: ( forceUiOnly ) =>
			apiFetch( 'migration/revert-legacy', {
				method: 'POST',
				body: { force_ui_only: forceUiOnly },
			} ),
	} );

	return {
		bootstrapQuery,
		acknowledgeMutation,
		revertMutation,
	};
};

export default useRevertLegacy;