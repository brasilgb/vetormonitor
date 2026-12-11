import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh items-center justify-center overflow-x-hidden bg-slate-950 p-5 text-slate-950 sm:p-8">
            <div className="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl shadow-blue-950/30 sm:p-8">
                <div className="flex flex-col gap-7">
                    <div className="flex flex-col items-center gap-4">
                        <img src="/images/abrasil-logo.png" alt="ABrasil Sistemas" className="h-14 w-auto object-contain" />
                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-semibold text-slate-950">{title}</h1>
                            <p className="text-center text-sm text-slate-600">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
