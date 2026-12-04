export const passwordStrengthHint = 'Minimal 8 karakter. Agar kuat, gunakan huruf kecil, huruf besar, angka, dan simbol.';

export function passwordStrength(password) {
    if (!password) return null;

    const kinds = [/[a-z]/, /[A-Z]/, /[0-9]/, /[^A-Za-z0-9\s]/].filter((pattern) => pattern.test(password)).length;
    if (password.length >= 8 && kinds === 4) return 'Kuat';
    if (password.length >= 8 && kinds >= 2) return 'Sedang';
    return 'Rendah';
}

export default function PasswordStrength({ password }) {
    const strength = passwordStrength(password);
    if (!strength) return null;

    return <div aria-live="polite" className="text-sm">
        <p className={`font-semibold ${strength === 'Kuat' ? 'text-teal-700' : strength === 'Sedang' ? 'text-amber-700' : 'text-red-700'}`}>Kekuatan password: {strength}</p>
    </div>;
}
