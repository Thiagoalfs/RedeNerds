import { CheckCircle2, Circle } from 'lucide-react';
import { cn } from '@/lib/utils';

export function checkPasswordRules(password: string, confirm?: string) {
    return {
        len: password.length >= 8,
        num: /[0-9]/.test(password),
        sym: /[^A-Za-z0-9]/.test(password),
        match: confirm !== undefined ? password.length > 0 && password === confirm : true,
    };
}

export function allPasswordRulesValid(password: string, confirm?: string): boolean {
    return Object.values(checkPasswordRules(password, confirm)).every(Boolean);
}

export function PasswordRulesChecklist({ password, confirm }: { password: string; confirm?: string }) {
    const checks = checkPasswordRules(password, confirm);
    const items = [
        { key: 'len', label: 'Mínimo de 8 caracteres', ok: checks.len },
        { key: 'num', label: 'Pelo menos 1 número (0–9)', ok: checks.num },
        { key: 'sym', label: 'Pelo menos 1 caractere especial (!@#$...)', ok: checks.sym },
        ...(confirm !== undefined
            ? [{ key: 'match', label: 'As duas senhas conferem', ok: checks.match }]
            : []),
    ];

    return (
        <div className="mt-2 grid gap-1 text-xs">
            {items.map((item) => (
                <div
                    key={item.key}
                    className={cn(
                        'flex items-center gap-2 transition-colors',
                        item.ok ? 'font-medium text-[#10b981]' : 'text-[#94a3b8]',
                    )}
                >
                    {item.ok ? (
                        <CheckCircle2 className="h-3.5 w-3.5 shrink-0" />
                    ) : (
                        <Circle className="h-3.5 w-3.5 shrink-0" />
                    )}
                    <span>{item.label}</span>
                </div>
            ))}
        </div>
    );
}
