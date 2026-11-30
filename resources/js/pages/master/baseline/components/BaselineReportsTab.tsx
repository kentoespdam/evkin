import { router, useForm } from "@inertiajs/react";
import { AlertCircle, RotateCcw, Save } from "lucide-react";
import { useMemo, useState } from "react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

export interface MasterReportItem {
	id: string;
	report_type_id: number;
	report_type_name: string;
	aspect_id: number;
	aspect_name: string;
	seq: number;
	urut: number;
	desc_indicator: string;
	desc_formula: string;
	unit: string;
	weight: number;
	formula: string;
	formula_indicator: string;
	with_rules: boolean;
	rules?: string | null;
}

export interface BaselineReportValue {
	nilai?: number | null;
	nilai_indicator?: number | null;
	nilai_bobot?: number | null;
}

interface BaselineReportsTabProps {
	year: number;
	masterReports: MasterReportItem[];
	baselineReports: Record<string, BaselineReportValue>;
	canEditReports: boolean;
}

export default function BaselineReportsTab({
	year,
	masterReports,
	baselineReports,
	canEditReports,
}: BaselineReportsTabProps) {
	const [selectedReportType, setSelectedReportType] = useState<string>("all");

	const reportTypes = useMemo(() => {
		const map = new Map<number, string>();
		masterReports.forEach((r) => {
			map.set(r.report_type_id, r.report_type_name);
		});
		return Array.from(map.entries()).map(([id, name]) => ({ id: String(id), name }));
	}, [masterReports]);

	const filteredReports = useMemo(() => {
		if (selectedReportType === "all") return masterReports;
		return masterReports.filter((r) => String(r.report_type_id) === selectedReportType);
	}, [masterReports, selectedReportType]);

	const { data, setData, post, processing } = useForm({
		year,
		master_report_ids: masterReports.map((r) => r.id),
		nilais: masterReports.map((r) => (baselineReports[r.id]?.nilai !== undefined ? baselineReports[r.id]?.nilai : "")),
		nilai_indicators: masterReports.map((r) =>
			baselineReports[r.id]?.nilai_indicator !== undefined ? baselineReports[r.id]?.nilai_indicator : "",
		),
		nilai_bobots: masterReports.map((r) =>
			baselineReports[r.id]?.nilai_bobot !== undefined ? baselineReports[r.id]?.nilai_bobot : "",
		),
	});

	const handleNilaiChange = (index: number, val: string) => {
		const updatedNilais = [...data.nilais];
		updatedNilais[index] = val;
		setData("nilais", updatedNilais);
	};

	const handleIndicatorChange = (index: number, val: string) => {
		const updatedIndicators = [...data.nilai_indicators];
		updatedIndicators[index] = val;
		setData("nilai_indicators", updatedIndicators);

		// Auto calculate weight: weight * indicator
		const mr = masterReports[index];
		if (mr && val !== "") {
			const indNum = Number.parseFloat(val);
			if (!Number.isNaN(indNum)) {
				const updatedBobots = [...data.nilai_bobots];
				updatedBobots[index] = Math.round(mr.weight * indNum * 100) / 100;
				setData("nilai_bobots", updatedBobots);
			}
		}
	};

	const handleBobotChange = (index: number, val: string) => {
		const updatedBobots = [...data.nilai_bobots];
		updatedBobots[index] = val;
		setData("nilai_bobots", updatedBobots);
	};

	const handleSubmit = (e: React.FormEvent) => {
		e.preventDefault();
		post("/master/baseline/reports", {
			preserveScroll: true,
		});
	};

	const handleReset = () => {
		if (confirm(`Yakin ingin mereset seluruh baseline laporan akhir tahun ${year}?`)) {
			router.delete(`/master/baseline/reports/${year}`, {
				preserveScroll: true,
			});
		}
	};

	return (
		<div className="space-y-4">
			<div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
				<div>
					<h3 className="text-lg font-medium">Nilai Capaian Laporan Akhir (Desember {year})</h3>
					<p className="text-sm text-muted-foreground">
						Masukkan nilai pencapaian laporan akhir (dari audit/BPKP) per indikator. Angka ini langsung ditampilkan pada
						kolom "Pencapaian Tahun Lalu" di laporan tahun berikutnya.
					</p>
				</div>
				<div className="flex items-center gap-2">
					<Select value={selectedReportType} onValueChange={setSelectedReportType}>
						<SelectTrigger className="w-[180px]">
							<SelectValue placeholder="Semua Tipe Laporan" />
						</SelectTrigger>
						<SelectContent>
							<SelectItem value="all">Semua Tipe</SelectItem>
							{reportTypes.map((rt) => (
								<SelectItem key={rt.id} value={rt.id}>
									{rt.name}
								</SelectItem>
							))}
						</SelectContent>
					</Select>
					{canEditReports && (
						<Button variant="outline" size="sm" onClick={handleReset} type="button" className="text-destructive">
							<RotateCcw className="h-4 w-4 mr-1" />
							Reset
						</Button>
					)}
				</div>
			</div>

			{!canEditReports && (
				<Alert variant="destructive">
					<AlertCircle className="h-4 w-4" />
					<AlertTitle>Perhatian</AlertTitle>
					<AlertDescription>
						Tahun {year} memiliki transaksi reguler aktif. Setup baseline laporan hanya dapat diatur untuk tahun sebelum
						transaksi aktif dimulai.
					</AlertDescription>
				</Alert>
			)}

			<form onSubmit={handleSubmit} className="space-y-4">
				<Card>
					<CardContent className="p-0">
						<Table>
							<TableHeader>
								<TableRow>
									<TableHead className="w-[50px] text-center">No</TableHead>
									<TableHead className="w-[120px]">Tipe</TableHead>
									<TableHead className="w-[180px]">Aspek</TableHead>
									<TableHead>Indikator</TableHead>
									<TableHead className="w-[80px] text-center">Bobot</TableHead>
									<TableHead className="w-[150px] text-center">Nilai Capaian</TableHead>
									<TableHead className="w-[130px] text-center">Nilai Indikator</TableHead>
									<TableHead className="w-[130px] text-center">Nilai Bobot</TableHead>
								</TableRow>
							</TableHeader>
							<TableBody>
								{filteredReports.map((item, displayIdx) => {
									const actualIdx = masterReports.findIndex((r) => r.id === item.id);
									return (
										<TableRow key={item.id}>
											<TableCell className="text-center font-mono text-xs">{displayIdx + 1}</TableCell>
											<TableCell>
												<Badge variant="outline">{item.report_type_name}</Badge>
											</TableCell>
											<TableCell className="text-sm font-medium">{item.aspect_name}</TableCell>
											<TableCell>
												<div className="font-semibold text-sm">{item.desc_indicator}</div>
												<div className="text-xs text-muted-foreground">{item.desc_formula}</div>
											</TableCell>
											<TableCell className="text-center font-mono text-sm">{item.weight}</TableCell>
											<TableCell>
												<Input
													type="number"
													step="any"
													value={data.nilais[actualIdx] ?? ""}
													onChange={(e) => handleNilaiChange(actualIdx, e.target.value)}
													disabled={!canEditReports || processing}
													placeholder="Kosongkan jika N/A"
													className="text-right font-mono"
												/>
											</TableCell>
											<TableCell>
												<Input
													type="number"
													step="1"
													min="0"
													max="10"
													value={data.nilai_indicators[actualIdx] ?? ""}
													onChange={(e) => handleIndicatorChange(actualIdx, e.target.value)}
													disabled={!canEditReports || processing}
													placeholder="0-10"
													className="text-right font-mono"
												/>
											</TableCell>
											<TableCell>
												<Input
													type="number"
													step="any"
													value={data.nilai_bobots[actualIdx] ?? ""}
													onChange={(e) => handleBobotChange(actualIdx, e.target.value)}
													disabled={!canEditReports || processing}
													placeholder="Bobot"
													className="text-right font-mono"
												/>
											</TableCell>
										</TableRow>
									);
								})}
							</TableBody>
						</Table>
					</CardContent>
				</Card>

				{canEditReports && (
					<div className="flex justify-end gap-2">
						<Button type="submit" disabled={processing}>
							<Save className="h-4 w-4 mr-2" />
							{processing ? "Menyimpan..." : "Simpan Baseline Laporan"}
						</Button>
					</div>
				)}
			</form>
		</div>
	);
}
