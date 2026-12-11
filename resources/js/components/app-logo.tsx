export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center overflow-hidden rounded-md bg-white p-1">
                <img src="/images/abrasil-logo.png" alt="ABrasil Sistemas" className="size-full object-contain" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    Monitor ABrasil
                </span>
            </div>
        </>
    );
}
