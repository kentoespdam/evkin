import { Head, router } from "@inertiajs/react";
import { CheckCircle2, Lock } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import AppLayout from "@/layouts/app-layout";
import { yearsList } from "@/lib/utils";
import type { BreadcrumbItem } from "@/types";
import BaselinePrevTab, { type PrevInputItem } from "./components/BaselinePrevTab";
import BaselineReportsTab, { type BaselineReportValue, type MasterReportItem } from "./components/BaselineReportsTab";
import BaselineTransaksiTab, { type MasterInputItem } from "./components/BaselineTransaksiTab";

interface BaselinePageProps {
	year: number;
	inputs: { data: MasterInputItem[] } | MasterInputItem[];
	desemberNilais: Record<string, number>;
	rekapNilais: Record<string, number>;
	masterReports: MasterReportItem[];
	baselineReports: Record<string, BaselineReportValue>;
	prevInputs: PrevInputItem[];
	missingPrevTokens: string[];
	isBaselineConfigured: boolean;
	isLocked: boolean;
	canEdit: boolean;
	canEditReports: boolean;
	canEditPrev: boolean;
	hasNextYearLocked: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
	{ title: "Beranda", href: "/dashboard" },
	{ title: "Master", href: "#" },
	{ title: "Setup Data Awal (Baseline)", href: "#" },
];

export default function BaselineIndex({
	year,
	inputs,
	desemberNilais,
	rekapNilais,
	masterReports,
	baselineReports,
	prevInputs,
	missingPrevTokens,
	isBaselineConfigured,
	isLocked,
	canEdit,
	canEditReports,
	canEditPrev,
	hasNextYearLocked,
}: BaselinePageProps) {
	const [activeTab, setActiveTab] = useState<string>("reports");

	useEffect(() => {
		const params = new URLSearchParams(window.location.search);
		const tab = params.get("tab");
		if (tab && ["reports", "prev", "transaksi"].includes(tab)) {
			setActiveTab(tab);
		}
	}, []);

	const availableYears = useMemo(() => {
		const currentYear = new Date().getFullYear();
		return yearsList(currentYear - 5, currentYear);
	}, []);

	const handleYearChange = (newYear: string) => {
		router.get(
			"/master/baseline",
			{ year: newYear, tab: activeTab },
			{
				preserveState: false,
			},
		);
	};

	return (
		<AppLayout breadcrumbs={breadcrumbs}>
			<Head title={`Setup Data Awal (Baseline) - ${year}`} />

			<div className="flex flex-col gap-6 p-4">
				<Card>
					<CardHeader className="gap-2 sm:flex-row sm:items-center sm:justify-between">
						<div className="space-y-1">
							<div className="flex items-center gap-2">
								<CardTitle className="text-2xl font-bold">Setup Data Awal (Baseline)</CardTitle>
								{isBaselineConfigured && (
									<Badge variant="outline" className="text-emerald-700 dark:text-emerald-400 border-emerald-500">
										<CheckCircle2 className="h-3 w-3 mr-1" />
										Baseline Tersimpan
									</Badge>
								)}
								{isLocked && (
									<Badge variant="secondary">
										<Lock className="h-3 w-3 mr-1" />
										Terkunci
									</Badge>
								)}
							</div>
							<CardDescription>
								Konfigurasi nilai dasar tahun {year} sebagai pembanding untuk Laporan Kinerja tahun {year + 1}.
							</CardDescription>
						</div>

						<div className="flex items-center gap-2">
							<span className="text-sm font-medium">Tahun Baseline:</span>
							<Select value={String(year)} onValueChange={handleYearChange}>
								<SelectTrigger className="w-[120px]">
									<SelectValue placeholder="Pilih Tahun" />
								</SelectTrigger>
								<SelectContent>
									{availableYears.map((y) => (
										<SelectItem key={y} value={String(y)}>
											{y}
										</SelectItem>
									))}
								</SelectContent>
							</Select>
						</div>
					</CardHeader>

					<CardContent className="space-y-6">
						<div className="flex border-b border-border">
							<button
								type="button"
								onClick={() => setActiveTab("reports")}
								className={`px-4 py-2.5 font-medium text-sm border-b-2 transition-colors ${
									activeTab === "reports"
										? "border-primary text-primary"
										: "border-transparent text-muted-foreground hover:text-foreground"
								}`}
							>
								1. Baseline Laporan Akhir
							</button>
							<button
								type="button"
								onClick={() => setActiveTab("prev")}
								className={`px-4 py-2.5 font-medium text-sm border-b-2 transition-colors flex items-center gap-1.5 ${
									activeTab === "prev"
										? "border-primary text-primary"
										: "border-transparent text-muted-foreground hover:text-foreground"
								}`}
							>
								2. Parameter Pembanding (_Prev)
								{missingPrevTokens.length > 0 && (
									<Badge variant="destructive" className="ml-1 px-1.5 py-0 text-xs">
										{missingPrevTokens.length}
									</Badge>
								)}
							</button>
							<button
								type="button"
								onClick={() => setActiveTab("transaksi")}
								className={`px-4 py-2.5 font-medium text-sm border-b-2 transition-colors ${
									activeTab === "transaksi"
										? "border-primary text-primary"
										: "border-transparent text-muted-foreground hover:text-foreground"
								}`}
							>
								3. Transaksi & Rekap Penuh
							</button>
						</div>

						{activeTab === "reports" && (
							<BaselineReportsTab
								year={year}
								masterReports={masterReports}
								baselineReports={baselineReports}
								canEditReports={canEditReports}
							/>
						)}

						{activeTab === "prev" && (
							<BaselinePrevTab
								year={year}
								prevInputs={prevInputs}
								missingPrevTokens={missingPrevTokens}
								canEditPrev={canEditPrev}
								hasNextYearLocked={hasNextYearLocked}
							/>
						)}

						{activeTab === "transaksi" && (
							<BaselineTransaksiTab
								year={year}
								inputs={inputs}
								desemberNilais={desemberNilais}
								rekapNilais={rekapNilais}
								canEdit={canEdit}
							/>
						)}
					</CardContent>
				</Card>
			</div>
		</AppLayout>
	);
}
