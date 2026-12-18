import { useFormContext, useWatch } from 'react-hook-form';

import SelectField from '@/components/form/select-field';
import SwitchField from '@/components/form/switch-field';
import ActionGroup from '@/components/ui/action-group';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import Flex from '@/components/ui/flex';
import { Separator } from '@/components/ui/separator';
import type { ProductsSettingsFormInput } from '@/features/settings/products/schemas/forms/products-settings-form';
import { cardStyles } from '@/theme/card-styles';
import { __ } from '@/wpi18n';

const permissionOptions = [
  { label: __('Verified buyers only', 'kirki-ecommerce'), value: 'verified_buyers' },
  { label: __('Any logged-in customer', 'kirki-ecommerce'), value: 'logged_in' },
];

const Review = () => {
  const { control } = useFormContext<ProductsSettingsFormInput>();
  const isEnabled = useWatch({ control, name: 'is_enabled_reviews' });
  const permission = useWatch({ control, name: 'review_permission' });

  return (
    <Card
      data-search-id="products.reviews"
      data-search-keywords="rating, star rating, feedback, testimonial, comment, who can review, moderation, publish"
      cssOverride={cardStyles.formCard}
    >
      <CardHeader>
        <Flex gap={4} align="center">
          <Flex direction="column" gap={1}>
            <CardTitle>{__('Reviews', 'kirki-ecommerce')}</CardTitle>
            <CardDescription>
              {__(
                'Let customers review the products they bought, and manage them on the Reviews page.',
                'kirki-ecommerce',
              )}
            </CardDescription>
          </Flex>
          <ActionGroup>
            <SwitchField<ProductsSettingsFormInput>
              name="is_enabled_reviews"
              ariaLabel={__('Enable reviews', 'kirki-ecommerce')}
            />
          </ActionGroup>
        </Flex>
      </CardHeader>
      {isEnabled && <Separator />}
      {isEnabled && (
        <CardContent>
          <Flex direction="column" gap={4}>
            <SelectField<ProductsSettingsFormInput>
              name="review_permission"
              label={__('Who can review', 'kirki-ecommerce')}
              options={permissionOptions}
              infoText={
                permission === 'logged_in'
                  ? __(
                      'Customers who bought the product still get a Verified buyer mark.',
                      'kirki-ecommerce',
                    )
                  : __(
                      'Only customers with a delivered order for the product can review it.',
                      'kirki-ecommerce',
                    )
              }
            />
            <SwitchField<ProductsSettingsFormInput>
              name="is_review_before_publishing"
              label={__('Review before publishing', 'kirki-ecommerce')}
              description={__(
                'New reviews with a title or text stay Pending until you publish them from the Reviews page. A star rating alone is published at once.',
                'kirki-ecommerce',
              )}
            />
          </Flex>
        </CardContent>
      )}
    </Card>
  );
};

Review.displayName = 'Review';

export default Review;
