(function(){
	// Floating chat removed — provide a minimal shim to avoid errors if this file is loaded.
	// Prefer using the in-page modal chatbot: openChatbotInModal(modalId, contentId)

	window.openFloatingChat = function(context){
		console.warn('Floating chat has been removed. Use the in-page Chatbot (openChatbotInModal). Context:', context);
		// If a modal-based helper exists, attempt to open it using common modal ids
		try {
			// If context looks like an element id for a modal content, attempt to open pdf viewer modal
			if (typeof openChatbotInModal === 'function') {
				// Best-effort: try common modal id + content id (pdfViewerModal/pdfViewerContent)
				if (document.getElementById('pdfViewerModal') && document.getElementById('pdfViewerContent')) {
					openChatbotInModal('pdfViewerModal','pdfViewerContent');
					return;
				}
				// fallback: call with generic modal if available
				openChatbotInModal('learningModal', 'learningContent');
			}
		} catch (e) {
			// ignore
		}
	};

	// Compatibility no-op for previous page code
	window._jaySetFloatingVisible = function(show){
		// no-op — floating widget removed
	};

	window.clearFloatingChatContext = function(){
		// no-op
	};
})();
