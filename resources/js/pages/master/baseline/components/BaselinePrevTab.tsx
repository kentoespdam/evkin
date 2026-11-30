import { useForm } from "@inertiajs/react";
import { AlertCircle, Save } from "lucide-react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

export interface PrevInputItem {
	id: string;
	kode: string;
	description: string;
	satuan: string;
	report_type_name: string;
	aspect_name: string;
	used_in_reports: string[];
	nilai?: number | null;
	is_baseline?: boolean;
}

interface BaselinePrevTabProps {
	year: number;
	prevInputs: PrevInputItem[];
	missingPrevTokens: string[];
	canEditPrev: boolean;
	hasNextYearLocked: boolean;
}

export default function BaselinePrevTab({
	year,
	prevInputs,
	missingPrevTokens,
	canEditPrev,
	hasNextYearLocked,
}: BaselinePrevTabProps) {
	const { data, setData, post, processing } = useForm({
		year,
		master_input_ids: prevInputs.map((item) => item.id),
		nilais: prevInputs.map((item) => (item.nilai !== null && item.nilai !== undefined ? item.nilai : "")),
	});

	const handleNilaiChange = (index: number, val: string) => {
		const updated = [...data.nilais];
		updated[index] = val;
		setData("nilais", updated);
	};

	const handleSubmit = (e: React.FormEvent) => {
		e.preventDefault();
		post("/master/baseline/prev", {
			preserveScroll: true,
		});
	};

	return (
		<div className="space-y-4">
			<div>
				<h3 className="text-lg font-medium">Parameter Pembanding Indikator Pertumbuhan (_Prev)</h3>
				<p className="text-sm text-muted-foreground">
					Indikator Kepmendagri/PUPR tahun {year + 1} yang mengukur pertumbuhan (misal: penambahan pelanggan,
					pertumbuhan laba, penurunan kehilangan air) membutuhkan nilai dasar Desember {year}.
				</p>
			</div>

			{hasNextYearLocked && (
				<Alert variant="destructive">
					<AlertCircle className="h-4 w-4" />
					<AlertTitle>Perhatian</AlertTitle>
					<AlertDescription>
						Tahun {year + 1} memiliki periode yang terkunci. Parameter pembanding tidak dapat diubah agar tidak
						memengaruhi data yang sudah difinalisasi.
					</AlertDescription>
				</Alert>
			)}

			{missingPrevTokens.length > 0 && (
				<Alert>
					<AlertCircle className="h-4 w-4" />
					<AlertTitle>Parameter Belum Lengkap</AlertTitle>
					<AlertDescription>
						Parameter pembanding berikut belum diatur: <strong>{missingPrevTokens.join(", ")}</strong>. Indikator
						pertumbuhan yang bergantung padanya akan menghasilkan 0.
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
									<TableHead className="w-[120px]">Kode Token</TableHead>
									<TableHead>Deskripsi Input</TableHead>
									<TableHead className="w-[100px]">Satuan</TableHead>
									<TableHead>Digunakan Pada Laporan</TableHead>
									<TableHead className="w-[180px] text-center">Nilai Des {year}</TableHead>
								</TableRow>
							</TableHeader>
							<TableBody>
								{prevInputs.length === 0 ? (
									<TableRow>
										<TableCell colSpan={6} className="text-center py-6 text-muted-foreground">
											Tidak ada rumus laporan yang membutuhkan parameter pembanding _Prev.
										</TableCell>
									</TableRow>
								) : (
									prevInputs.map((item, index) => (
										<TableRow key={item.id}>
											<TableCell className="text-center font-mono text-xs">{index + 1}</TableCell>
											<TableCell>
												<Badge variant="outline" className="font-mono">
													{item.kode}_Prev
												</Badge>
											</TableCell>
											<TableCell>
												<div className="font-medium text-sm">{item.description}</div>
												<div className="text-xs text-muted-foreground">
													{item.report_type_name} &bull; {item.aspect_name}
												</div>
											</TableCell>
											<TableCell className="text-sm font-mono">{item.satuan || "-"}</TableCell>
											<TableCell>
												<div className="flex flex-wrap gap-1">
													{item.used_in_reports.map((name) => (
														<Badge key={name} variant="secondary" className="text-xs font-normal">
															{name}
														</Badge>
													))}
												</div>
											</TableCell>
											<TableCell>
												<Input
													type="number"
													step="any"
													value={data.nilais[index] ?? ""}
													onChange={(e) => handleNilaiChange(index, e.target.value)}
													disabled={!canEditPrev || processing}
													placeholder="Kosongkan jika N/A"
													className="text-right font-mono"
												/>
											</TableCell>
										</TableRow>
									))
								)}
							</TableBody>
						</Table>
					</CardContent>
				</Card>

				{canEditPrev && prevInputs.length > 0 && (
					<div className="flex justify-end gap-2">
						<Button type="submit" disabled={processing}>
							<Save className="h-4 w-4 mr-2" />
							{processing ? "Menyimpan..." : "Simpan Parameter _Prev"}
						</Button>
					</div>
				)}
			</form>
		</div>
	);
}
