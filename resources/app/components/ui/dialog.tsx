import { type CSSObject, keyframes } from '@emotion/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import {
  type ComponentPropsWithoutRef,
  type ComponentRef,
  forwardRef,
  type HTMLAttributes,
} from 'react';

import Button from '@/components/ui/button';
import { useWordpressMedia } from '@/hooks';
import { getPortalContainer } from '@/libs/portal-container';
import { theme } from '@/theme';
import { defineStyles, mergeCss, scopedMerge } from '@/theme/mixins';
import { isTinyMceFloatPanelNode } from '@/utils/richtext';

const Dialog = DialogPrimitive.Root;

const DialogTrigger = DialogPrimitive.Trigger;

const DialogPortal = ({ ...props }: ComponentPropsWithoutRef<typeof DialogPrimitive.Portal>) => {
  return <DialogPrimitive.Portal container={getPortalContainer()} {...props} />;
};

DialogPortal.displayName = 'DialogPortal';

const DialogClose = DialogPrimitive.Close;

type DialogOverlayProps = Omit<
  ComponentPropsWithoutRef<typeof DialogPrimitive.Overlay>,
  'className'
> & {
  cssOverride?: CSSObject;
};

const DialogOverlay = forwardRef<ComponentRef<typeof DialogPrimitive.Overlay>, DialogOverlayProps>(
  (props, ref) => {
    const { cssOverride, ...rest } = props;

    return (
      <DialogPrimitive.Overlay ref={ref} css={scopedMerge(styles.overlay, cssOverride)} {...rest} />
    );
  },
);

DialogOverlay.displayName = 'DialogOverlay';

type DialogContentProps = Omit<
  ComponentPropsWithoutRef<typeof DialogPrimitive.Content>,
  'className'
> & {
  cssOverride?: CSSObject;
  overlayCssOverride?: CSSObject;
};

const DialogContent = forwardRef<ComponentRef<typeof DialogPrimitive.Content>, DialogContentProps>(
  (props, ref) => {
    const { cssOverride, overlayCssOverride, children, ...rest } = props;
    const { isWpMediaFrameOpen, isWpMediaNode } = useWordpressMedia();

    return (
      <DialogPortal>
        <DialogOverlay cssOverride={overlayCssOverride} />
        <DialogPrimitive.Content
          ref={ref}
          css={scopedMerge(styles.content, cssOverride)}
          onEscapeKeyDown={(event) => {
            if (isWpMediaFrameOpen()) {
              event.preventDefault();
              return;
            }

            rest.onEscapeKeyDown?.(event);
          }}
          onInteractOutside={(event) => {
            const target = event.detail.originalEvent.target;

            if (isWpMediaNode(target) || isTinyMceFloatPanelNode(target)) {
              event.preventDefault();
              return;
            }

            rest.onInteractOutside?.(event);
          }}
          {...rest}
        >
          {children}
        </DialogPrimitive.Content>
      </DialogPortal>
    );
  },
);

DialogContent.displayName = 'DialogContent';

const DialogCloseButton = forwardRef<HTMLButtonElement, ComponentPropsWithoutRef<typeof Button>>(
  (props, ref) => {
    const { cssOverride, ...rest } = props;

    return (
      <DialogPrimitive.Close asChild>
        <Button
          ref={ref}
          variant="ghost"
          size="icon"
          aria-label="Close"
          cssOverride={mergeCss(styles.closeButton, cssOverride)}
          {...rest}
        >
          <X size={16} aria-hidden="true" />
        </Button>
      </DialogPrimitive.Close>
    );
  },
);

DialogCloseButton.displayName = 'DialogCloseButton';

type DialogSectionProps = Omit<HTMLAttributes<HTMLDivElement>, 'className'> & {
  cssOverride?: CSSObject;
};

const DialogHeader = (props: DialogSectionProps) => {
  const { cssOverride, ...rest } = props;

  return <div css={scopedMerge(styles.header, cssOverride)} {...rest} />;
};

DialogHeader.displayName = 'DialogHeader';

const DialogFooter = (props: DialogSectionProps) => {
  const { cssOverride, ...rest } = props;

  return <div css={scopedMerge(styles.footer, cssOverride)} {...rest} />;
};

DialogFooter.displayName = 'DialogFooter';

const DialogBody = (props: DialogSectionProps) => {
  const { cssOverride, ...rest } = props;

  return <div css={scopedMerge(styles.body, cssOverride)} {...rest} />;
};

DialogBody.displayName = 'DialogBody';

type DialogTitleProps = Omit<
  ComponentPropsWithoutRef<typeof DialogPrimitive.Title>,
  'className'
> & {
  cssOverride?: CSSObject;
};

const DialogTitle = forwardRef<ComponentRef<typeof DialogPrimitive.Title>, DialogTitleProps>(
  (props, ref) => {
    const { cssOverride, ...rest } = props;

    return (
      <DialogPrimitive.Title ref={ref} css={scopedMerge(styles.title, cssOverride)} {...rest} />
    );
  },
);

DialogTitle.displayName = 'DialogTitle';

type DialogDescriptionProps = Omit<
  ComponentPropsWithoutRef<typeof DialogPrimitive.Description>,
  'className'
> & {
  cssOverride?: CSSObject;
};

const DialogDescription = forwardRef<
  ComponentRef<typeof DialogPrimitive.Description>,
  DialogDescriptionProps
>((props, ref) => {
  const { cssOverride, ...rest } = props;

  return (
    <DialogPrimitive.Description
      ref={ref}
      css={scopedMerge(styles.description, cssOverride)}
      {...rest}
    />
  );
});

DialogDescription.displayName = 'DialogDescription';

export {
  Dialog,
  DialogBody,
  DialogClose,
  DialogCloseButton,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogOverlay,
  DialogPortal,
  DialogTitle,
  DialogTrigger,
};

const dialogOverlayIn = keyframes({
  from: { opacity: 0 },
  to: { opacity: 1 },
});

const dialogOverlayOut = keyframes({
  from: { opacity: 1 },
  to: { opacity: 0 },
});

const dialogContentIn = keyframes({
  from: {
    opacity: 0,
    transform: 'translate(-50%, -50%) scale(0.95)',
  },
  to: {
    opacity: 1,
    transform: 'translate(-50%, -50%) scale(1)',
  },
});

const dialogContentOut = keyframes({
  from: {
    opacity: 1,
    transform: 'translate(-50%, -50%) scale(1)',
  },
  to: {
    opacity: 0,
    transform: 'translate(-50%, -50%) scale(0.95)',
  },
});

const styles = defineStyles({
  overlay: {
    position: 'fixed',
    inset: 0,
    zIndex: theme.zIndex.dialogOverlay,
    background: 'rgba(0, 0, 0, 0.6)',
    backdropFilter: 'blur(4px)',
    WebkitBackdropFilter: 'blur(4px)',
    '&[data-state="open"]': {
      animation: `${dialogOverlayIn} 150ms ease`,
    },
    '&[data-state="closed"]': {
      animation: `${dialogOverlayOut} 150ms ease`,
    },
  },
  content: {
    position: 'fixed',
    left: '50%',
    top: '50%',
    zIndex: theme.zIndex.dialogContent,
    display: 'flex',
    flexDirection: 'column',
    width: '512px',
    maxWidth: `calc(100vw - ${theme.spacing[8]})`,
    maxHeight: '85%',
    transform: 'translate(-50%, -50%)',
    border: `1px solid ${theme.colors.border.default}`,
    borderRadius: theme.radius.xl,
    backgroundColor: theme.colors.background.fill,
    boxShadow: theme.shadow.lg,
    overflow: 'hidden',
    color: theme.colors.text.primary,
    '&:focus, &:focus-visible': {
      outline: 'none',
    },
    '&[data-state="open"]': {
      animation: `${dialogContentIn} 200ms ease`,
    },
    '&[data-state="closed"]': {
      animation: `${dialogContentOut} 200ms ease`,
    },
    '& > form': {
      display: 'flex',
      flexDirection: 'column',
      minHeight: 0,
    },
  },
  closeButton: {
    position: 'absolute',
    top: theme.spacing[1],
    right: theme.spacing[1],
  },
  header: {
    display: 'flex',
    flexDirection: 'column',
    justifyContent: 'center',
    flexShrink: 0,
    rowGap: theme.spacing[2],
    padding: `${theme.spacing[3]} ${theme.spacing[4]}`,
    paddingRight: theme.spacing[12],
    borderBottom: `1px solid ${theme.colors.border.secondary}`,
    // minHeight: 56,
  },
  footer: {
    display: 'flex',
    alignItems: 'center',
    flexShrink: 0,
    justifyContent: 'flex-end',
    columnGap: theme.spacing[2],
    padding: `${theme.spacing[3]} ${theme.spacing[4]}`,
    borderTop: `1px solid ${theme.colors.border.secondary}`,
  },
  title: {
    margin: 0,
    ...theme.typography.heading6('semibold'),
    color: theme.colors.text.primary,
  },
  description: {
    margin: 0,
    ...theme.typography.small(),
    color: theme.colors.text.secondary,
    overflowY: 'auto',
  },
  body: {
    display: 'flex',
    flexDirection: 'column',
    rowGap: theme.spacing[2],
    paddingInline: theme.spacing[4],
    paddingBlock: theme.spacing[2],
    overflowY: 'auto',
  },
});
