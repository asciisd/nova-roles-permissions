/**
 * Shows the server's message for a failed request, or `fallback` when the
 * response carries none (network errors, unexpected 500s).
 */
export function reportFailure(error, fallback) {
  Nova.error(error.response?.data?.message ?? fallback)
}
