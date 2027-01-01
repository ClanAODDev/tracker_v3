interface ChoiceInputsProps {
    type: 'radio' | 'checkbox';
    name: string;
    options: Array<{ value: string; label: string }>;
    selected: string[];
    onChange: (selected: string[]) => void;
    required?: boolean;
}

export function ChoiceInputs({ type, name, options, selected, onChange, required }: ChoiceInputsProps) {
    function toggle(value: string, checked: boolean) {
        if (type === 'radio') {
            onChange([value]);
        } else {
            onChange(checked ? [...selected, value] : selected.filter((v) => v !== value));
        }
    }

    return options.map((option) => (
        <label key={option.value} className="flex items-center gap-2 text-sm">
            <input
                type={type}
                name={name}
                checked={selected.includes(option.value)}
                onChange={(e) => toggle(option.value, e.target.checked)}
                required={type === 'radio' && required}
                className={type === 'checkbox' ? 'accent-primary' : undefined}
            />
            {option.label}
        </label>
    ));
}
