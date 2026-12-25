interface InputErrorProps {
    message?: string;
}

export function InputError({ message }: InputErrorProps) {
    if (!message) {
        return null;
    }

    return <p className="mt-1 text-xs font-medium text-rose-600">{message}</p>;
}
