/**
 * Alpine component: reviewEmails
 * Stops and starts the review request emails from the signed link in those emails.
 */

import { reviewsApi } from '../api/reviews';

type ReviewEmailsConfig = { userId: number; token: string; isSubscribed: boolean };

export function reviewEmails({ userId, token, isSubscribed }: ReviewEmailsConfig) {
  return {
    isSubscribed,
    isSaving: false,
    error: '',

    async save(nextIsSubscribed: boolean) {
      this.isSaving = true;
      this.error = '';

      try {
        await reviewsApi.updateEmailPreference(userId, token, nextIsSubscribed);
        this.isSubscribed = nextIsSubscribed;
      } catch (error) {
        this.error = (error as Error).message;
      } finally {
        this.isSaving = false;
      }
    },
  };
}
