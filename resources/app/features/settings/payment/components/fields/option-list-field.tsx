import { Check, ChevronDown, Plus, X } from 'lucide-react';
import { type ReactNode, useEffect, useId, useRef, useState } from 'react';
import { useController, useFormContext, useFormState, useWatch } from 'react-hook-form';

import Badge from '@/components/ui/badge';
import Button from '@/components/ui/button';
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/components/ui/command';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import Flex from '@/components/ui/flex';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import Text from '@/components/ui/text';
import { theme } from '@/theme';
import { defineStyles, itemCenter, mergeCss, scoped, uiFocusRing } from '@/theme/mixins';
import { isDefined } from '@/utils/object';
import { __, _n, sprintf } from '@/wpi18n';

const SEARCH_THRESHOLD = 10;

type OptionField = {
  name: string;
  required?: boolean;
};

type ListOption<TField extends OptionField> = {
  value: string;
  label: string;
  group?: string;
  fields?: TField[];
};

type OptionListFieldProps<TField extends OptionField> = {
  name: string;
  label?: string;
  infoText?: string;
  options: ListOption<TField>[];
  renderField: (field: TField, index: number) => ReactNode;
};

const isEmptyValue = (value: unknown) =>
  !isDefined(value) || (typeof value === 'string' && value.trim() === '');

const groupOptions = <TField extends OptionField>(options: ListOption<TField>[]) => {
  const groups = new Map<string, ListOption<TField>[]>();

  options.forEach((option) => {
    const group = option.group ?? '';
    groups.set(group, [...(groups.get(group) ?? []), option]);
  });

  return [...groups.entries()];
};

const OptionListField = <TField extends OptionField>({
  name,
  label,
  infoText,
  options,
  renderField,
}: OptionListFieldProps<TField>) => {
  const { control } = useFormContext<Record<string, unknown>>();
  const { field, fieldState } = useController({ control, name });
  const { errors } = useFormState({ control });
  const formValues = useWatch({ control });
  const [isExpanded, setIsExpanded] = useState(true);
  const [isMenuOpen, setIsMenuOpen] = useState(false);
  const [openOptions, setOpenOptions] = useState<string[]>([]);
  const [search, setSearch] = useState('');
  const addButtonRef = useRef<HTMLButtonElement>(null);
  const commandRef = useRef<HTMLDivElement>(null);
  const id = useId();

  const addedValues = Array.isArray(field.value) ? (field.value as string[]) : [];
  const addedOptions = addedValues.flatMap(
    (value) => options.find((option) => option.value === value) ?? [],
  );
  const hasSearch = options.length > SEARCH_THRESHOLD;
  const query = search.trim().toLowerCase();
  const matchingGroups = groupOptions(
    options.filter((option) => option.label.toLowerCase().includes(query)),
  );

  const needsSetup = (option: ListOption<TField>) =>
    (option.fields ?? []).some(
      (optionField) => optionField.required && isEmptyValue(formValues[optionField.name]),
    );
  const setupCount = addedOptions.filter(needsSetup).length;

  const invalidOptions = addedOptions
    .filter((option) => option.fields?.some((optionField) => errors[optionField.name]))
    .map((option) => option.value)
    .join(',');

  useEffect(() => {
    if (!invalidOptions) {
      return;
    }

    setIsExpanded(true);
    setOpenOptions((current) => [...new Set([...current, ...invalidOptions.split(',')])]);
  }, [invalidOptions]);

  const closeOption = (value: string) => {
    setOpenOptions((current) => current.filter((item) => item !== value));
  };

  const handleRemove = (value: string) => {
    field.onChange(addedValues.filter((item) => item !== value));
    closeOption(value);
  };

  const handleToggle = (option: ListOption<TField>) => {
    if (addedValues.includes(option.value)) {
      handleRemove(option.value);
      return;
    }

    field.onChange([...addedValues, option.value]);
    setIsExpanded(true);

    if (needsSetup(option)) {
      setOpenOptions((current) => [...current, option.value]);
    }
  };

  const handleMenuOpenChange = (open: boolean) => {
    setIsMenuOpen(open);
    setSearch('');
  };

  const summary = (
    <Flex direction="column" grow={1} cssOverride={styles.summary}>
      <Text variant="tiny" color="secondary">
        {addedOptions.length > 0
          ? sprintf(
              /* translators: 1: number of added options, 2: number of all options. */
              __('%1$d of %2$d added', 'kirki-ecommerce'),
              addedOptions.length,
              options.length,
            )
          : __('No option is added. Use + to add one.', 'kirki-ecommerce')}
      </Text>
      {setupCount > 0 && (
        <Text variant="tiny" color="warning">
          {sprintf(
            /* translators: %d: number of options. */
            _n('%d option needs setup', '%d options need setup', setupCount, 'kirki-ecommerce'),
            setupCount,
          )}
        </Text>
      )}
    </Flex>
  );

  return (
    <Field data-invalid={fieldState.invalid || undefined}>
      {label && (
        <FieldLabel id={`${id}-label`} infoText={infoText}>
          {label}
        </FieldLabel>
      )}
      <div
        role="group"
        aria-labelledby={label ? `${id}-label` : undefined}
        css={scoped(styles.card)}
      >
        <div css={scoped(styles.header)}>
          {addedOptions.length > 0 ? (
            <button
              type="button"
              aria-expanded={isExpanded}
              css={scoped(styles.toggle)}
              onClick={() => setIsExpanded(!isExpanded)}
            >
              {summary}
              <ChevronDown
                size={16}
                aria-hidden="true"
                css={scoped(mergeCss(styles.chevron, isExpanded && styles.chevronOpen))}
              />
            </button>
          ) : (
            summary
          )}
          <Popover modal open={isMenuOpen} onOpenChange={handleMenuOpenChange}>
            <PopoverTrigger asChild>
              <Button
                ref={addButtonRef}
                variant="outline"
                size="icon-sm"
                aria-label={__('Add an option', 'kirki-ecommerce')}
              >
                <Plus aria-hidden="true" />
              </Button>
            </PopoverTrigger>
            <PopoverContent
              align="end"
              cssOverride={styles.menu}
              onOpenAutoFocus={(event) => {
                if (!hasSearch) {
                  event.preventDefault();
                  commandRef.current?.focus();
                }
              }}
            >
              <Command ref={commandRef} shouldFilter={false}>
                {hasSearch && (
                  <CommandInput
                    wrapperCss={styles.menuSearch}
                    value={search}
                    onValueChange={setSearch}
                    placeholder={__('Search...', 'kirki-ecommerce')}
                    aria-label={__('Search options', 'kirki-ecommerce')}
                  />
                )}
                <CommandList>
                  <CommandEmpty>{__('No results found.', 'kirki-ecommerce')}</CommandEmpty>
                  {matchingGroups.map(([group, groupedOptions]) => (
                    <CommandGroup
                      key={group}
                      heading={group || undefined}
                      cssOverride={styles.menuGroup}
                    >
                      {groupedOptions.map((option) => {
                        const isAdded = addedValues.includes(option.value);

                        return (
                          <CommandItem
                            key={option.value}
                            value={option.value}
                            aria-checked={isAdded}
                            cssOverride={styles.menuItem}
                            onSelect={() => handleToggle(option)}
                          >
                            {option.label}
                            {isAdded && <Check size={16} aria-hidden="true" />}
                          </CommandItem>
                        );
                      })}
                    </CommandGroup>
                  ))}
                </CommandList>
              </Command>
            </PopoverContent>
          </Popover>
        </div>
        {isExpanded &&
          addedOptions.map((option) => {
            const isOpen = openOptions.includes(option.value);
            const hasFields = Boolean(option.fields?.length);

            return (
              <div key={option.value} css={scoped(styles.row)}>
                <div css={scoped(styles.rowHeader)}>
                  {hasFields ? (
                    <button
                      type="button"
                      aria-expanded={isOpen}
                      css={scoped(styles.toggle)}
                      onClick={() => {
                        if (isOpen) {
                          closeOption(option.value);
                          return;
                        }

                        setOpenOptions([...openOptions, option.value]);
                      }}
                    >
                      <span css={scoped(styles.optionLabel)}>{option.label}</span>
                      {needsSetup(option) && (
                        <Badge variant="warning" size="sm">
                          {__('Needs setup', 'kirki-ecommerce')}
                        </Badge>
                      )}
                      <ChevronDown
                        size={16}
                        aria-hidden="true"
                        css={scoped(mergeCss(styles.chevron, isOpen && styles.chevronOpen))}
                      />
                    </button>
                  ) : (
                    <span css={scoped(styles.optionLabel)}>{option.label}</span>
                  )}
                  <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label={sprintf(
                      /* translators: %s: option name. */
                      __('Remove %s', 'kirki-ecommerce'),
                      option.label,
                    )}
                    onClick={() => {
                      handleRemove(option.value);
                      addButtonRef.current?.focus();
                    }}
                  >
                    <X aria-hidden="true" />
                  </Button>
                </div>
                {hasFields && isOpen && (
                  <Flex direction="column" gap={4} cssOverride={styles.optionFields}>
                    {option.fields?.map(renderField)}
                  </Flex>
                )}
              </div>
            );
          })}
      </div>
      {fieldState.invalid && <FieldError errors={[fieldState.error]} />}
    </Field>
  );
};

OptionListField.displayName = 'OptionListField';

export default OptionListField;
export type { ListOption };

const styles = defineStyles({
  card: {
    width: '100%',
    border: `1px solid ${theme.colors.border.default}`,
    borderRadius: theme.radius.md,
    overflow: 'hidden',
  },
  header: {
    ...itemCenter(),
    justifyContent: 'space-between',
    gap: theme.spacing[2],
    minHeight: '44px',
    padding: `${theme.spacing[1]} ${theme.spacing[3]}`,
  },
  summary: {
    minWidth: 0,
    textAlign: 'left',
  },
  toggle: {
    ...itemCenter(),
    flex: 1,
    alignSelf: 'stretch',
    gap: theme.spacing[2],
    minWidth: 0,
    padding: 0,
    border: 'none',
    borderRadius: theme.radius.sm,
    background: 'none',
    color: 'inherit',
    font: 'inherit',
    textAlign: 'left',
    cursor: 'pointer',
    '&:focus-visible': {
      ...uiFocusRing(theme),
    },
  },
  chevron: {
    flexShrink: 0,
    color: theme.colors.icon.secondary,
    transition: 'transform 150ms ease',
  },
  chevronOpen: {
    transform: 'rotate(180deg)',
  },
  menu: {
    width: '280px',
    padding: 0,
  },
  menuSearch: {
    boxSizing: 'border-box',
    height: '40px',
    padding: `0 ${theme.spacing[3]}`,
  },
  menuGroup: {
    '& [cmdk-group-heading]': {
      padding: `${theme.spacing[1]} ${theme.spacing[2]}`,
      ...theme.typography.tiny(),
      color: theme.colors.text.secondary,
    },
  },
  menuItem: {
    justifyContent: 'space-between',
  },
  row: {
    borderTop: `1px solid ${theme.colors.border.default}`,
  },
  rowHeader: {
    ...itemCenter(),
    gap: theme.spacing[2],
    minHeight: '36px',
    padding: `${theme.spacing[1]} ${theme.spacing[3]}`,
  },
  optionLabel: {
    flex: 1,
    minWidth: 0,
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap',
    ...theme.typography.small(),
    color: theme.colors.text.primary,
  },
  optionFields: {
    padding: `${theme.spacing[1]} ${theme.spacing[3]} ${theme.spacing[3]}`,
  },
});
