import { Head, Link } from "@inertiajs/react";
import { AlertCircle } from "lucide-react";
import { useMemo } from "react";
import PerhitunganReports from "@/components/reports/table/perhitungan_report";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import AppLayout from "@/layouts/app-layout";
import type { BreadcrumbItem } from "@/types";
import type { PerhitunganReportProps } from "@/types/perhitungan-reports";
import PerhitunganReportIndexFilter from "./filter_index";

const breadcrumbs: BreadcrumbItem[] = [
	{ title: "Beranda", href: "/dashboard" },
	{ title: "Laporan", href: "#" },
];

const ReportPerhitungan = ({
	masterReports,
	reportTypes,
	aspects,
	reports,
	missingPrevWarnings,
	filters,
}: PerhitunganReportProps) => {
	const jenisReport = useMemo(
		() => reportTypes.find((rt) => rt.id === filters.report_type_id) ?? reportTypes[0],
		[filters, reportTypes],
	);

	return (
		<AppLayout breadcrumbs={breadcrumbs}>
			<Head title="Laporan Perhitungan" />
			<div className="flex flex-col gap-6 p-4">
				{missingPrevWarnings && missingPrevWarnings.length > 0 && (
					<Alert variant="destructive">
						<AlertCircle className="h-4 w-4" />
						<AlertTitle>Perhatian: Parameter Pembanding Tahun Lalu Belum Diisi!</AlertTitle>
						<AlertDescription className="flex items-center justify-between gap-4 mt-1">
							<span>
								Terdapat parameter pembanding Desember {filters.year - 1} yang belum diatur:{" "}
								<strong>{missingPrevWarnings.join(", ")}</strong>. Indikator pertumbuhan yang bergantung pada parameter
								ini akan bernilai 0.
							</span>
							<Link
								href={`/master/baseline?year=${filters.year - 1}&tab=prev`}
								className="whitespace-nowrap font-semibold underline hover:text-white"
							>
								Atur Parameter Sekarang &rarr;
							</Link>
						</AlertDescription>
					</Alert>
				)}

				<Card>
					<CardHeader className="gap-2 sm:flex-row sm:items-center sm:justify-between">
						<div className="space-y-1">
							<CardTitle className="text-2xl font-bold">
								Laporan <span className="uppercase">{jenisReport?.name}</span> -{" "}
								<span className="font-semibold">{filters.year}</span>
							</CardTitle>
							<CardDescription>
								Hasil perhitungan Laporan <span className="uppercase">{jenisReport?.name}</span> tahun:{" "}
								<span>{filters.year}</span>
							</CardDescription>
						</div>
						{/* Optional export buttons could go here */}
					</CardHeader>
					<CardContent className="space-y-6">
						<PerhitunganReportIndexFilter filters={filters} reportTypes={reportTypes} />
						<PerhitunganReports
							aspects={aspects}
							masterReports={masterReports}
							reportTypes={jenisReport}
							reports={reports}
							year={filters.year}
						/>
					</CardContent>
				</Card>
			</div>
		</AppLayout>
	);
};

export default ReportPerhitungan;
