import { Card, CardContent } from '@/components/ui/card';
import Flex from '@/components/ui/flex';
import { PageContent } from '@/components/ui/page';
import Skeleton from '@/components/ui/skeleton';
import { cardStyles } from '@/theme/card-styles';
import { defineStyles } from '@/theme/mixins';

const FieldSkeleton = () => (
  <Flex direction="column" gap={2}>
    <Skeleton width={96} height={12} />
    <Skeleton height={36} />
  </Flex>
);

FieldSkeleton.displayName = 'FieldSkeleton';

const CardSkeleton = ({ fields }: { fields: number }) => (
  <Card cssOverride={cardStyles.formCard}>
    <CardContent>
      <Flex direction="column" gap={4}>
        <Flex direction="column" gap={2}>
          <Skeleton width={160} height={16} />
          <Skeleton width={240} height={12} />
        </Flex>
        {Array.from({ length: fields }, (_, index) => (
          <FieldSkeleton key={index} />
        ))}
      </Flex>
    </CardContent>
  </Card>
);

CardSkeleton.displayName = 'CardSkeleton';

const PreviewSkeleton = () => (
  <Card cssOverride={cardStyles.formCard}>
    <CardContent>
      <Flex direction="column" gap={3}>
        <Skeleton width={120} height={16} />
        <Skeleton height={12} />
        <Skeleton height={12} />
        <Skeleton width="60%" height={12} />
      </Flex>
    </CardContent>
  </Card>
);

PreviewSkeleton.displayName = 'PreviewSkeleton';

const CouponFormSkeleton = () => {
  return (
    <PageContent>
      <Flex gap={4} cssOverride={styles.row}>
        <Flex direction="column" gap={4} cssOverride={styles.mainColumn}>
          <Skeleton height={36} />
          <CardSkeleton fields={5} />
          <CardSkeleton fields={3} />
        </Flex>
        <Flex direction="column" gap={4} cssOverride={styles.sideColumn}>
          <PreviewSkeleton />
        </Flex>
      </Flex>
    </PageContent>
  );
};

CouponFormSkeleton.displayName = 'CouponFormSkeleton';

export default CouponFormSkeleton;

const styles = defineStyles({
  row: {
    width: '100%',
    alignItems: 'flex-start',
  },
  mainColumn: {
    width: '70%',
  },
  sideColumn: {
    width: '30%',
  },
});
