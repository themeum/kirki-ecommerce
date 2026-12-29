import { Check, Copy } from 'lucide-react';
import { useEffect, useState } from 'react';

import Button from '@/components/ui/button';
import Flex from '@/components/ui/flex';
import Text from '@/components/ui/text';
import { theme } from '@/theme';
import { defineStyles, itemCenter, scoped } from '@/theme/mixins';
import { copyToClipboard } from '@/utils';
import { __ } from '@/wpi18n';

const COPIED_STATE_MS = 2000;

type WebhookUrlProps = {
  url: string;
};

const WebhookUrl = ({ url }: WebhookUrlProps) => {
  const [isCopied, setIsCopied] = useState(false);

  useEffect(() => {
    if (!isCopied) {
      return;
    }

    const timer = setTimeout(() => setIsCopied(false), COPIED_STATE_MS);

    return () => clearTimeout(timer);
  }, [isCopied]);

  const handleCopy = async () => {
    setIsCopied(await copyToClipboard(url, { showSuccessToast: false }));
  };

  return (
    <div css={scoped(styles.box)}>
      <Flex direction="column" gap={1} cssOverride={styles.content}>
        <Text variant="small" weight="medium">
          {__('Webhook URL', 'kirki-ecommerce')}
        </Text>
        <span css={scoped(styles.url)}>{url}</span>
      </Flex>
      <Button
        variant="ghost"
        size="icon-sm"
        aria-label={
          isCopied
            ? __('Webhook URL copied', 'kirki-ecommerce')
            : __('Copy webhook URL', 'kirki-ecommerce')
        }
        onClick={() => void handleCopy()}
      >
        {isCopied ? (
          <Check aria-hidden="true" color={theme.colors.icon.success} />
        ) : (
          <Copy aria-hidden="true" />
        )}
      </Button>
    </div>
  );
};

WebhookUrl.displayName = 'WebhookUrl';

export default WebhookUrl;

const styles = defineStyles({
  box: {
    ...itemCenter(),
    justifyContent: 'space-between',
    gap: theme.spacing[2],
    padding: `${theme.spacing[2]} ${theme.spacing[2]} ${theme.spacing[2]} ${theme.spacing[3]}`,
    borderRadius: theme.radius.md,
    backgroundColor: theme.colors.background.surfaceAlt,
  },
  content: {
    minWidth: 0,
  },
  url: {
    overflowWrap: 'anywhere',
    ...theme.typography.tiny(),
    color: theme.colors.text.primary,
  },
});
